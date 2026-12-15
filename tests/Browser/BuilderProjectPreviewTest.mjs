import assert from 'node:assert/strict';
import {test} from 'node:test';
import {environment, fits} from './media-workspace-environment.mjs';

test('the owner checks native multipart package bytes without writing to a fresh Builder site', {timeout:30000},async t=>{
    const {page,context,control,origin,login}=await environment(t,{viewport:{width:320,height:900},javaScriptEnabled:false});
    const bytes=Buffer.from(await control({op:'project-setup'}),'base64');
    const root=origin+'/services/13/builder', preview=root+'/project-preview';
    const pre=await control({op:'project-target-state'});
    assert.equal((await page.goto(root)).status(),200);
    const fromBuilder=page.getByRole('link',{name:'Preview a SiteCritter project',exact:true});
    await fromBuilder.press('Enter');
    await page.waitForURL(preview);
    const file=page.getByLabel('SiteCritter project file',{exact:true});
    await file.setInputFiles({name:'not-repeated-private.sitecritter',mimeType:'application/zip',buffer:bytes});
    const button=page.getByRole('button',{name:'Check project',exact:true});
    const [posted]=await Promise.all([page.waitForResponse(res=>res.url()===preview && res.request().method()==='POST'),button.press('Enter')]);
    assert.equal(posted.status(),200);
    assert.equal(posted.headers()['cache-control'],'private, no-store');
    assert.equal(posted.headers()['referrer-policy'],'no-referrer');
    assert.match(posted.request().headers()['content-type'],/^multipart\/form-data; boundary=/);
    const summary=page.getByRole('region',{name:'Project checked',exact:true});
    await summary.waitFor();
    assert.deepEqual(await summary.locator('dd').allTextContents(),['1','1','1','0','2']);
    assert.ok(await summary.getByRole('status').getByText('Nothing was imported or published.').isVisible());
    assert.doesNotMatch(await page.content(),/Private incoming|Never reflected|not-repeated-private|media-one\.png/);
    assert.equal(await page.getByRole('button',{name:/save|publish|import/i}).count(),0);
    await fits(page);
    await page.evaluate(()=>{document.documentElement.style.fontSize='200%';});
    await fits(page);
    assert.deepEqual(await control({op:'project-target-state'}),pre);

    const fields={_csrf:await page.locator('[name=_csrf]').first().inputValue(),target:await page.locator('[name=target]').inputValue(),
        project:{name:'source.sitecritter',mimeType:'application/zip',buffer:bytes}};
    const deniedCsrf=await context.request.post(preview,{multipart:{...fields,_csrf:'wrong'}});
    assert.equal(deniedCsrf.status(),403);
    assert.equal(deniedCsrf.headers()['cache-control'],'private, no-store');
    const invalid=await context.request.post(preview,{multipart:{...fields,project:{...fields.project,buffer:Buffer.from('Not a native archive')}}});
    assert.equal(invalid.status(),400);
    const help=page.getByRole('region',{name:'Choose the right import'});
    assert.match(await help.innerText(),/HTML ZIP:[\s\S]*index\.html or index\.htm[\s\S]*Site import/);
    assert.match(await help.innerText(),/Site\.pro Backup\/Restore archive:[\s\S]*not an HTML export[\s\S]*SiteCritter support/);
    for(const kind of ['html','vendor-placeholder']){
        const buffer=Buffer.from(await control({op:'project-other-format',kind}),'base64');
        const wrongFormat=await context.request.post(preview,{multipart:{...fields,project:{...fields.project,buffer}}});
        assert.equal(wrongFormat.status(),400);
        assert.match(await wrongFormat.text(),/Site\.pro Backup\/Restore archive/);
        assert.doesNotMatch(await wrongFormat.text(),/id="project-check-title"/);
    }
    assert.deepEqual(await control({op:'project-target-state'}),pre);
    const existing=origin+'/services/10/builder/project-preview';
    const ordinary=await context.request.get(existing);
    assert.equal(ordinary.status(),200);
    assert.match(await ordinary.text(),/not an empty, unpublished Builder target/);
    assert.doesNotMatch(await ordinary.text(),/name="project"/);
    const reject=await context.request.post(existing,{multipart:fields});
    assert.equal(reject.status(),409);
    assert.deepEqual(await control({op:'project-target-state'}),pre);

    await control({op:'project-stale'});
    const replacement=await control({op:'project-target-state'});
    const stale=await context.request.post(preview,{multipart:fields});
    assert.equal(stale.status(),409);
    assert.doesNotMatch(await stale.text(),/id="project-check-title"/);
    assert.deepEqual(await control({op:'project-target-state'}),replacement);
    await login('other-media-owner@example.test');
    const foreign=await context.request.post(preview,{multipart:fields});
    assert.equal(foreign.status(),404);
    assert.doesNotMatch(await foreign.text(),/Fresh project target|Changed fresh|Private incoming/);
    assert.equal(foreign.headers()['referrer-policy'],'no-referrer');
    await login('media-admin@example.test');
    const admin=await context.request.get(preview);
    assert.equal(admin.status(),404);
    assert.doesNotMatch(await admin.text(),/Changed fresh|Private incoming/);
    assert.deepEqual(await control({op:'project-target-state'}),replacement);
});


test('page-less sites with saved business records are not fresh project targets', {timeout:30000},async t=>{
    const {page,context,control,origin}=await environment(t,{viewport:{width:390,height:900}});
    const bytes=Buffer.from(await control({op:'project-setup'}),'base64');
    const preview=origin+'/services/13/builder/project-preview';
    assert.equal((await page.goto(preview)).status(),200);
    const fields={_csrf:await page.locator('[name=_csrf]').first().inputValue(),target:await page.locator('[name=target]').inputValue(),
        project:{name:'source.sitecritter',mimeType:'application/zip',buffer:bytes}};
    for (const kind of ['receipt','estimate','forum','membership']) {
        assert.equal(await control({op:'project-history',kind}),1);
        const occupied=await context.request.get(preview);
        assert.equal(occupied.status(),200);
        const html=await occupied.text();
        assert.match(html,/not an empty, unpublished Builder target/);
        assert.doesNotMatch(html,/name="project"|Private fixture|visitor@example|private-fixture-member/);
        const refused=await context.request.post(preview,{multipart:fields});
        assert.equal(refused.status(),409);
        assert.equal(refused.headers()['cache-control'],'private, no-store');
        assert.doesNotMatch(await refused.text(),/id="project-check-title"|Private fixture|visitor@example|private-fixture-member/);
        assert.equal(await control({op:'project-history',kind,read:true}),1);
        assert.equal(await control({op:'project-history',kind,remove:true}),0);
    }
    assert.equal(await control({op:'project-history',kind:'estimate',other:true}),1);
    const isolated=await context.request.post(preview,{multipart:fields});
    assert.equal(isolated.status(),200);
    assert.match(await isolated.text(),/id="project-check-title"/);
    assert.doesNotMatch(await isolated.text(),/Private fixture quote|Private quote notes/);
    const saved=await control({op:'project-target-state'});
    assert.equal(saved.pages,0);
    assert.equal(saved.releases,0);
});

test('Owners can compare a package locally and correct the file without replacing the receipt', {timeout: 45000}, async t => {
    const {page, control, origin} = await environment(t, {viewport: {width: 390, height: 940}, colorScheme: 'dark'});
    const bytes = Buffer.from(await control({op: 'project-setup'}), 'base64');
    await control({op: 'project-checked'});
    const root = origin + '/services/13/builder';
    const file = {name: 'customer-file.sitecritter', mimeType: 'application/zip', buffer: bytes};
    const before = await control({op: 'project-target-state'});
    const posts = [];
    page.on('request', request => {
        if (request.method() === 'POST') posts.push(request.url());
    });
    await page.goto(root + '/project-preview');
    const choose = page.getByLabel('SiteCritter project file', {exact: true});
    const check = page.getByRole('button', {name: 'Check project', exact: true});
    await choose.setInputFiles({...file, buffer: Buffer.alloc(0)});
    await check.press('Enter');
    await page.getByText(/This file is empty/).waitFor();
    await choose.evaluate(input => {
        const transfer = new DataTransfer();
        transfer.items.add(new File([new Uint8Array(16777216 + 65537)], 'large.sitecritter'));
        input.files = transfer.files;
        input.dispatchEvent(new Event('change'));
    });
    await check.press('Enter');
    await page.getByText(/This file is too large/).waitFor();
    assert.deepEqual(posts, []);
    await choose.setInputFiles(file);
    await page.getByText(/Ready to check/).waitFor();
    await check.press('Enter');
    const confirm = page.getByLabel('Confirm the same project file', {exact: true});
    await confirm.waitFor();
    const save = page.getByRole('button', {name: 'Save project draft', exact: true});
    const wrong = {...file, buffer: Buffer.from(bytes)};
    wrong.buffer[12] ^= 1;
    await confirm.setInputFiles(wrong);
    await page.getByText(/Different file/).waitFor();
    await save.press('Enter');
    assert.equal(await confirm.getAttribute('aria-invalid'), 'true');
    assert.deepEqual(posts, [root + '/project-preview']);
    assert.deepEqual(await control({op: 'project-target-state'}), before);

    // A stale digest completion cannot approve a subsequent file selection.
    await page.evaluate(() => {
        const read = File.prototype.arrayBuffer;
        File.prototype.arrayBuffer = function () {
            File.prototype.arrayBuffer = read;
            return new Promise(resolve => { window.finishRead = () => resolve(read.call(this)); });
        };
    });
    await confirm.setInputFiles(file);
    await page.getByText(/Comparing the selected file/).waitFor();
    await confirm.setInputFiles(wrong);
    await page.getByText(/Different file/).waitFor();
    await page.evaluate(() => window.finishRead());
    for (const width of [320, 390, 768, 1200, 1440]) {
        await page.setViewportSize({width, height: 900});
        for (const scale of [100, 200]) {
            await page.evaluate(scale => { document.documentElement.style.fontSize = scale + '%'; }, scale);
            await fits(page);
            assert.ok(await confirm.evaluate(input => !input.validity.valid));
        }
    }
    await confirm.setInputFiles([]);
    assert.equal(await page.locator('#project-save-feedback').textContent(), '');
    await confirm.setInputFiles({...file, name: 'renamed.sitecritter'});
    await page.getByText('File matches the checked project.').waitFor();
    assert.ok(await confirm.evaluate(input => input.validity.valid));
    assert.doesNotMatch(await page.content(), /Private incoming|customer-file|renamed\.sitecritter/);
    await save.press('Enter');
    await page.waitForURL(/\/services\/13\/builder\/pages\/\d+$/);
    assert.deepEqual(posts, [root + '/project-preview', root + '/project-draft']);
    const saved = await control({op: 'project-target-state'});
    assert.equal(saved.pages, 1);
    assert.equal(saved.releases, 0);
});

test('An unavailable browser comparison keeps server validation and a path back after a superseded receipt', async t => {
    const {page, context, control, origin} = await environment(t);
    const bytes = Buffer.from(await control({op: 'project-setup'}), 'base64');
    await control({op: 'project-checked'});
    const root = origin + '/services/13/builder';
    const file = {name: 'never-echo.sitecritter', mimeType: 'application/zip', buffer: bytes};
    const before = await control({op: 'project-target-state'});
    await page.addInitScript(() => { Object.defineProperty(crypto, 'subtle', {value: undefined}); });
    await page.goto(root + '/project-preview');
    await page.getByLabel('SiteCritter project file', {exact: true}).setInputFiles(file);
    await page.getByRole('button', {name: 'Check project', exact: true}).press('Enter');
    const confirm = page.getByLabel('Confirm the same project file', {exact: true});
    await confirm.setInputFiles(file);
    await page.getByText('SiteCritter will compare the file when you save.').waitFor();
    const receipt = await page.locator('[name=receipt]').inputValue();
    const fields = await page.locator('form[action$="/project-preview"]').evaluate(form => ({
        _csrf: form.elements._csrf.value, target: form.elements.target.value,
    }));
    const replacement = await context.request.post(root + '/project-preview', {multipart: {...fields, project: file}});
    assert.equal(replacement.status(), 200);
    const [blocked] = await Promise.all([
        page.waitForResponse(response => response.url() === root + '/project-draft'),
        page.getByRole('button', {name: 'Save project draft', exact: true}).press('Enter'),
    ]);
    assert.equal(blocked.status(), 409);
    assert.equal(blocked.headers()['cache-control'], 'private, no-store');
    await page.getByRole('alert').filter({hasText: 'preview expired or changed'}).waitFor();
    assert.ok(!(await page.content()).includes(receipt));
    assert.doesNotMatch(await page.content(), /never-echo|Private incoming/);
    assert.equal(await page.locator('input[type=file]').count(), 0);
    await page.getByRole('link', {name: 'Return to project check'}).press('Enter');
    await page.waitForURL(root + '/project-preview');
    assert.equal(await page.locator('[name=receipt]').count(), 0);
    assert.deepEqual(await control({op: 'project-target-state'}), before);
});
