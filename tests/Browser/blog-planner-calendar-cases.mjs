import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';

export function registerPlannerCalendarTests({environment, origin, planner}) {
    async function download(page) {
        const link = page.getByRole('link', {name:'Download private calendar (.ics)', exact:true});
        await link.focus();
        assert.equal(await link.evaluate(el => el === document.activeElement), true);
        assert.ok((await link.boundingBox()).height >= 44);
        const pending = page.waitForEvent('download');
        await page.keyboard.press('Enter');
        const file = await pending;
        assert.equal(await file.failure(), null);
        assert.equal(file.suggestedFilename(), 'sitecritter-editorial-2030-04.ics');
        return readFileSync(await file.path(), 'utf8').replace(/\r\n /g, '');
    }

    for (const [width, theme] of [[390,'light'], [1440,'dark']]) {
        test(`native private calendar download keeps applied filters and recorded instants ${width} ${theme}`, async t => {
            const e = await environment(t, {width, theme, javascript:false});
            await e.page.goto(origin + planner + '&topic=Garden&q=Garden');
            const before = e.state();
            const help = e.page.locator('details').filter({has:e.page.getByText('About calendar downloads', {exact:true})});
            assert.equal(await help.evaluate(el => el.open), false, 'guidance is optional');
            const body = await download(e.page);
            assert.equal((body.match(/BEGIN:VEVENT/g) || []).length, 1);
            assert.match(body, /SUMMARY:Blog plan: Garden & Guide/);
            assert.match(body, /DTSTART:20300410T130000Z/);
            assert.match(body, /STATUS:TENTATIVE/);
            assert.ok(!body.includes('Workshop how-to') && !body.includes('Saved text for'));
            assert.deepEqual(e.state(), before);
            assert.equal(e.posts.length, 0);
        });
    }

    test('native calendar download includes later pages at 320px dark with enlarged text', async t => {
        const e = await environment(t, {width:320, theme:'dark', javascript:false});
        await e.control('busy');
        const before = e.state();
        await e.page.goto(origin + planner);
        await e.page.getByRole('link', {name:'More plans in this month', exact:true}).click();
        await e.page.getByRole('link', {name:'First plan page', exact:true}).waitFor();
        await e.page.evaluate(() => document.documentElement.style.fontSize = '200%');
        const href = await e.page.getByRole('link', {name:'Download private calendar (.ics)', exact:true}).getAttribute('href');
        assert.equal(new URL(href, origin).searchParams.has('after'), false);
        const body = await download(e.page);
        const expected = before.website_blog_publication_plans.filter(p => Number(p.cancelled) === 0).length;
        assert.equal((body.match(/BEGIN:VEVENT/g) || []).length, expected, 'the file covers the whole filtered month');
        assert.match(body, /Bulk plan 101/);
        assert.equal(await e.page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        assert.deepEqual(e.state(), before);
        assert.equal(e.posts.length, 0);
    });

    test('native cancelled-plan calendar explains cancellation without a confirmed publication event', async t => {
        const e = await environment(t, {width:390, theme:'light', javascript:false});
        await e.page.goto(origin + planner + '&cancelled=1&q=Cancelled');
        const before = e.state(), body = await download(e.page);
        assert.equal((body.match(/BEGIN:VEVENT/g) || []).length, 1);
        assert.match(body, /STATUS:CANCELLED/);
        assert.ok(body.includes('private plan was cancelled'));
        assert.ok(!body.includes('STATUS:CONFIRMED') && !body.includes('VALARM'));
        assert.deepEqual(e.state(), before);
        assert.equal(e.posts.length, 0);
    });

    test('calendar requests cannot download another owner plans or bypass sign-in', async t => {
        const e = await environment(t, {width:390, theme:'light', javascript:false});
        const downloads = []; e.page.on('download', file => downloads.push(file));
        await e.control('foreign');
        const before = e.state();
        const denied = await e.page.goto(origin + planner + '&format=ical');
        assert.equal(denied.status(), 404);
        assert.equal(await denied.headerValue('content-disposition'), null);
        assert.ok(!(await e.page.content()).includes('Garden & Guide'));
        await e.control('signed-out');
        await e.page.goto(origin + planner + '&format=ical');
        await e.page.getByRole('heading', {name:'Sign in', exact:true}).waitFor();
        assert.deepEqual(downloads, []);
        assert.deepEqual(e.state(), before);
        assert.equal(e.posts.length, 0);
    });
}
