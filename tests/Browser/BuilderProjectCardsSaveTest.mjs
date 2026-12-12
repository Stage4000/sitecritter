import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';
import {test} from 'node:test';
import {environment,png} from './media-workspace-environment.mjs';

test('Cards and FAQ round-trip through project Save, the visual editor and explicit checked publication',{timeout:65000},async t=>{
    const {page,context,control,origin,upload}=await environment(t,{viewport:{width:800,height:950}});
    await control({op:'project-setup'});
    const nativeUpload=await upload({name:'Synthetic trail original.png'});
    assert.equal(nativeUpload.status(),303);
    const packageBytes=Buffer.from(await control({op:'project-native-cards-package'}),'base64');
    await control({op:'project-checked'});
    const file={name:'cards.sitecritter',mimeType:'application/zip',buffer:packageBytes};
    const root=origin+'/services/13/builder';
    await page.goto(root+'/project-preview');
    await page.getByLabel('SiteCritter project file',{exact:true}).setInputFiles(file);
    await page.getByRole('button',{name:'Check project',exact:true}).press('Enter');
    const form=page.locator('form[action$="/project-draft"]');
    const payload={_csrf:await form.locator('[name=_csrf]').inputValue(),receipt:await form.locator('[name=receipt]').inputValue(),project:file};
    const saved=await context.request.post(root+'/project-draft',{multipart:payload,maxRedirects:0});
    assert.equal(saved.status(),303);
    const editor=saved.headers().location;
    assert.deepEqual(await control({op:'project-assets'}),{pictures:1,receipts:1});
    const checkDraft=async expected=>{
        assert.equal((await page.goto(origin+editor+'/preview')).status(),200);
        const cards=page.locator('.builder-cards .builder-entry');
        assert.deepEqual(await cards.locator('h3').allTextContents(),expected);
        assert.deepEqual(await cards.locator('.content-copy').allTextContents(),['Cross beside the water.','Continue past the cedar.']);
        const media=await cards.locator('img').evaluateAll(images=>images.map(img=>[img.getAttribute('src'),img.getAttribute('alt')]));
        assert.deepEqual(media.map(x=>x[1]),['','Cedar gate close-up']);
        assert.equal(media[0][0],media[1][0]);
        const privatePath=new URL(media[0][0],origin).pathname;
        assert.match(privatePath,/\/services\/13\/builder\/project-media\/[a-f0-9]{32}$/);
        assert.deepEqual(await (await context.request.get(origin+privatePath)).body(),png);
        assert.equal(await cards.first().getByRole('link',{name:'Open overlook'}).getAttribute('href'),'/reach');
        assert.equal(await cards.last().getByRole('link').count(),0);
        const summary=page.locator('.builder-faq summary');
        assert.deepEqual(await summary.allTextContents(),['When does the trail open?','Can I bring a dog?']);
        await summary.first().press('Enter');
        await page.getByText('The gate opens at dawn.',{exact:true}).waitFor({state:'visible'});
        return privatePath;
    };
    const privatePath=await checkDraft(['West bridge','East gate']);
    await page.goto(origin+editor);
    const summary=page.locator('#block-studio .studio-block-summary').filter({hasText:'Walk highlights'});
    await summary.waitFor();
    const wrapper=summary.locator('..');
    if(await wrapper.getAttribute('open')===null) await summary.press('Enter');
    const entry=wrapper.locator('details').filter({has:page.locator('summary',{hasText:/card 2/i})}).last();
    await entry.waitFor();
    if(await entry.getAttribute('open')===null) await entry.locator('summary').first().press('Enter');
    await wrapper.getByLabel('Card 2 heading',{exact:true}).fill('East gate, edited');
    const stack=JSON.parse(await page.locator('[name=block_stack_json]').inputValue());
    const cards=stack.find(block=>block.type==='cards');
    assert.equal(cards.style.animation,'rise');
    assert.equal(stack.find(block=>block.type==='faq').style.animation,'soft-fade');
    assert.deepEqual(cards.items.map(item=>item.image_url),[privatePath,privatePath]);
    assert.deepEqual(cards.items.map(item=>item.image_alt),['','Cedar gate close-up']);
    assert.deepEqual(cards.items[0].button,{label:'Open overlook',url:'/reach'});
    const [edited]=await Promise.all([page.waitForResponse(r=>r.url()===origin+editor&&r.request().method()==='POST'),
        page.locator('#builder-save-button').press('Enter')]);
    assert.ok([200,302,303].includes(edited.status()));
    assert.equal(await checkDraft(['West bridge','East gate, edited']),privatePath);

    const retainedRevision=await control({op:'project-remove-current-placement'});
    assert.equal((await page.goto(origin+editor+'/preview')).status(),200);
    await page.getByRole('heading',{name:'Temporary text-only draft',exact:true}).waitFor();
    assert.equal(await page.locator('img[src*="/builder/project-media/"]').count(),0);
    assert.deepEqual(await control({op:'project-assets'}),{pictures:1,receipts:1},'Do not collect images still referenced by restorable history');
    assert.deepEqual(await (await context.request.get(origin+privatePath)).body(),png);
    const withoutPlacement=await control({op:'project-reexport',mode:'no-current-reference',path:privatePath});
    assert.equal(withoutPlacement.manifest.assets.length,0);
    assert.equal(withoutPlacement.contains_source_reference,false);
    const restoreNumber=async (number,expected)=>{
        await page.goto(origin+editor);
        const restore=page.getByRole('button',{name:'Restore revision '+number+' as draft',exact:true});
        await restore.focus();
        assert.equal(await restore.evaluate(button=>button===document.activeElement),true);
        const [restored]=await Promise.all([
            page.waitForResponse(r=>r.url()===origin+editor+'/revisions/restore'&&r.request().method()==='POST'),
            restore.press('Enter'),
        ]);
        assert.ok([302,303].includes(restored.status()));
        await page.waitForURL(url=>url.hash==='#builder-revision-history');
        await page.getByText('Earlier design restored as a new draft.',{exact:false}).waitFor();
        assert.equal(await checkDraft(expected),privatePath);
    };
    await restoreNumber(1,['West bridge','East gate']);
    await restoreNumber(retainedRevision,['West bridge','East gate, edited']);
    const stable=await control({op:'project-target-state'});
    for(const mode of ['foreign-owner','foreign-path','foreign-row','corrupt']) {
        const withheld=await control({op:'project-reexport',mode,path:privatePath});
        assert.match(withheld.refused,/source is unavailable|picture is unavailable|operator|ownership|website unavailable/i,mode);
        assert.equal(withheld.pages,undefined);
        assert.equal(withheld.images,undefined);
        assert.ok(!withheld.refused.includes(privatePath));
        assert.deepEqual(await control({op:'project-target-state'}),stable);
    }
    const reexport=await control({op:'project-reexport',path:privatePath});
    assert.equal(reexport.contains_source_reference,false);
    assert.deepEqual(Object.keys(reexport.images),['image-1']);
    assert.deepEqual(Buffer.from(reexport.images['image-1'],'base64'),png);
    assert.deepEqual(reexport.manifest.pages.map(p=>p.route),['/','/reach']);
    const exportedCards=reexport.pages[0].blocks.find(b=>b.type==='cards');
    assert.deepEqual(exportedCards.items.map(i=>[i.heading,i.image_asset,i.image_alt]),[
        ['West bridge','image-1',''],['East gate, edited','image-1','Cedar gate close-up'],
    ]);
    assert.deepEqual(exportedCards.items[0].button,{label:'Open overlook',route:'/reach'});
    const exportedFaq=reexport.pages[0].blocks.find(b=>b.type==='faq');
    assert.deepEqual(exportedFaq.entries,[
        {question:'When does the trail open?',answer:'The gate opens at dawn.'},
        {question:'Can I bring a dog?',answer:'Yes, please use a leash.'},
    ]);
    assert.deepEqual(await control({op:'project-target-state'}),stable);

    assert.deepEqual(await control({op:'project-legacy-publish-attempt'}),{
        published:false,notice:'Private project pictures require checked publication. Restore the checked release binding.',
    });
    assert.deepEqual(await control({op:'project-target-state'}),stable,'Legacy publication cannot emit a private card picture');
    const publicPath='/media/'+createHash('sha256').update(png).digest('hex')+'.png';
    for(const path of ['/',publicPath,privatePath]) assert.equal((await control({op:'project-public',path})).status,404);
    await page.goto(root+'/releases');
    await page.getByLabel('I approve selecting this reviewed release.').check();
    await page.getByRole('button',{name:'Publish checked release',exact:true}).press('Enter');
    await page.getByRole('status').filter({hasText:'Checked release selected'}).waitFor();
    const selected=await control({op:'project-public',path:'/'});
    const html=Buffer.from(selected.body,'base64').toString('utf8');
    assert.equal(selected.status,200);
    assert.match(html,/href="\/reach\/?">Open overlook<\/a>/);
    assert.match(html,/When does the trail open\?/);
    assert.ok(html.indexOf('When does the trail open?')<html.indexOf('Can I bring a dog?'));
    assert.ok(html.indexOf('West bridge')<html.indexOf('East gate, edited'));
    const renderedCards=html.match(/<section\b[^>]*\bclass="[^"]*\bbuilder-cards\b[^"]*"[^>]*>[\s\S]*?<\/section>/)?.[0]??'';
    assert.ok(renderedCards.includes('src="'+publicPath+'" alt=""'));
    assert.ok(renderedCards.includes('src="'+publicPath+'" alt="Cedar gate close-up"'));
    const linked=await control({op:'project-public',path:'/reach/'});
    assert.equal(linked.status,200);
    assert.match(Buffer.from(linked.body,'base64').toString('utf8'),/Reach our team/);
    assert.ok(!html.includes(privatePath));
    assert.equal((await control({op:'project-public',path:privatePath})).status,404);
    assert.deepEqual(Buffer.from((await control({op:'project-public',path:publicPath})).body,'base64'),png);
});

test('Quick Facts and FAQ survive together in native project Save as ordered editable text',{timeout:65000},async t=>{
    const {page,context,control,origin}=await environment(t,{viewport:{width:390,height:900}});
    await control({op:'project-setup'});
    const bytes=Buffer.from(await control({op:'project-native-facts-package'}),'base64');
    await control({op:'project-checked'});
    const file={name:'trail.sitecritter',mimeType:'application/zip',buffer:bytes};
    const root=origin+'/services/13/builder';
    await page.goto(root+'/project-preview');
    await page.getByLabel('SiteCritter project file',{exact:true}).setInputFiles(file);
    await page.getByRole('button',{name:'Check project',exact:true}).press('Enter');
    const form=page.locator('form[action$="/project-draft"]');
    const payload={_csrf:await form.locator('[name=_csrf]').inputValue(),receipt:await form.locator('[name=receipt]').inputValue(),project:file};
    const saved=await context.request.post(root+'/project-draft',{multipart:payload,maxRedirects:0});
    assert.equal(saved.status(),303);
    const editor=saved.headers().location;
    assert.deepEqual(await control({op:'project-assets'}),{pictures:0,receipts:1});
    const assertPreview=async distance=>{
        assert.equal((await page.goto(origin+editor+'/preview')).status(),200);
        assert.equal(await page.locator('.builder-faq-entries summary').innerText(),'Where is the gate?');
        assert.deepEqual(await page.locator('.builder-fact-list, .builder-faq-entries').evaluateAll(nodes =>
            nodes.map(el => el.classList.contains('builder-fact-list') ? 'facts' : 'faq')),['facts','faq']);
        const list=page.locator('.builder-fact-list');
        assert.match(await list.innerText(),new RegExp(distance+'\\s+Loop distance\\s+Dawn\\s+Gate opens'));
    };
    await assertPreview('2 km');
    await page.goto(origin+editor);
    const heading=page.locator('#block-studio .studio-block-summary').filter({hasText:'Before you go'});
    await heading.waitFor();
    if(await heading.locator('..').getAttribute('open')===null) await heading.press('Enter');
    const input=heading.locator('..').getByLabel('Value 1',{exact:true});
    await input.fill('3 km');
    const edited=await Promise.all([page.waitForResponse(r=>r.url()===origin+editor&&r.request().method()==='POST'),
        page.locator('#builder-save-button').press('Enter')]);
    assert.ok([200,302,303].includes(edited[0].status()));
    await assertPreview('3 km');
    assert.equal((await control({op:'project-public',path:'/'})).status,404);
});

test('Native Highlights keep their order, duplicate text and style in editable private project drafts',{timeout:60000},async t=>{
    const {page,context,control,origin}=await environment(t,{viewport:{width:800,height:950}});
    await control({op:'project-setup'});
    const file={name:'highlights.sitecritter',mimeType:'application/zip',
        buffer:Buffer.from(await control({op:'project-native-features-package'}),'base64')};
    await control({op:'project-checked'});
    const root=origin+'/services/13/builder';
    await page.goto(root+'/project-preview');
    await page.getByLabel('SiteCritter project file',{exact:true}).setInputFiles(file);
    await page.getByRole('button',{name:'Check project',exact:true}).press('Enter');
    const form=page.locator('form[action$="/project-draft"]');
    const payload={_csrf:await form.locator('[name=_csrf]').inputValue(),receipt:await form.locator('[name=receipt]').inputValue(),project:file};
    const saved=await context.request.post(root+'/project-draft',{multipart:payload,maxRedirects:0});
    assert.equal(saved.status(),303);
    const editor=saved.headers().location;
    const testPreview=async (items)=>{
        assert.equal((await page.goto(origin+editor+'/preview')).status(),200);
        assert.deepEqual(await page.locator('h2').filter({hasText:/A day outside|Trail highlights|Find the trail/}).allTextContents(),
            ['A day outside','Trail highlights','Find the trail']);
        assert.deepEqual(await page.locator('li').filter({hasText:/River crossing|Marked trail|Well-marked trail/}).allTextContents(),items);
    };
    const original=['River crossing','Marked trail','River crossing'];
    await testPreview(original);
    await page.goto(origin+editor);
    const summary=page.locator('#block-studio .studio-block-summary').filter({hasText:'Trail highlights'});
    await summary.waitFor();
    if(await summary.locator('..').getAttribute('open')===null) await summary.press('Enter');
    const field=summary.locator('..').getByLabel('Bullet points, one per line (up to 12)',{exact:true});
    assert.equal(await field.inputValue(),original.join('\n'));
    const edited=['River crossing','Well-marked trail','River crossing'];
    await field.fill(edited.join('\n'));
    const stack=JSON.parse(await page.locator('[name=block_stack_json]').inputValue());
    assert.deepEqual(stack.map(block=>block.type),['content','features','content']);
    assert.deepEqual(stack[1].items,edited);
    assert.deepEqual(stack[1].style,{layout:'split',tone:'tint',spacing:'roomy',animation:'rise'});
    const [response]=await Promise.all([page.waitForResponse(r=>r.url()===origin+editor&&r.request().method()==='POST'),
        page.locator('#builder-save-button').press('Enter')]);
    assert.ok([200,302,303].includes(response.status()));
    await testPreview(edited);
    assert.deepEqual(await control({op:'project-assets'}),{pictures:0,receipts:1});
    assert.equal((await control({op:'project-public',path:'/'})).status,404);
});
