import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';
import {test} from 'node:test';
import {browser,environment,png} from './media-workspace-environment.mjs';

test('two imported pages preserve exact reciprocal links and shared private images, or roll back together',{timeout:45000},async t=>{
    const {page,context,control,origin,ready}=await environment(t,{viewport:{width:390,height:950},javaScriptEnabled:false});
    const project=Buffer.from(await control({op:'project-setup',pages:2,variant:'two-images'}),'base64');
    await control({op:'project-checked',allowSave:false});
    const root=origin+'/services/13/builder',preview=root+'/project-preview',save=root+'/project-draft';
    const file={name:'two-pages.sitecritter',mimeType:'application/zip',buffer:project};
    assert.equal((await page.goto(preview)).status(),200);
    const original=await control({op:'project-target-state'});
    for (const pin of [0,10]) {
        if (pin !== 0) await control({op:'project-save-pin',service:pin});
        await page.getByLabel('SiteCritter project file',{exact:true}).setInputFiles(file);
        await page.getByRole('button',{name:'Check project',exact:true}).press('Enter');
        await page.getByRole('region',{name:'Project checked'}).waitFor();
        assert.match(await page.getByText('Not eligible to save.',{exact:true}).locator('..').innerText(),/Draft Save is not enabled/);
        assert.equal(await page.locator('form[action$="/project-draft"]').count(),0);
        const denied = await context.request.post(save,{multipart:{project:file},maxRedirects:0});
        assert.equal(denied.status(),404);
        assert.equal(denied.headers()['cache-control'],'private, no-store');
        assert.deepEqual(await control({op:'project-target-state'}),original);
        assert.deepEqual(await control({op:'project-assets'}),{pictures:0,receipts:0});
    }
    await control({op:'project-save-pin',service:13});

    for (const [variant,pages,error] of [['unsupported',1,/cannot yet preserve/],['oversize',2,/4 MiB draft preparation limit/]]) {
        const invalid=Buffer.from(await control({op:'project-fixture-archive',variant,pages}),'base64');
        await page.getByLabel('SiteCritter project file',{exact:true}).setInputFiles({...file,buffer:invalid});
        await page.getByRole('button',{name:'Check project',exact:true}).press('Enter');
        await page.getByRole('region',{name:'Project checked'}).waitFor();
        assert.match(await page.getByText('Not eligible to save.',{exact:true}).locator('..').innerText(),error);
        assert.equal(await page.locator('form[action$="/project-draft"]').count(),0);
        assert.deepEqual(await control({op:'project-target-state'}),original);
        assert.deepEqual(await control({op:'project-assets'}),{pictures:0,receipts:0});
    }
    for(const [gate,block] of [['project-plan-quota',/image storage allowance is full/],['project-hide-private-storage',/image storage allowance could not be verified/]]) {
        await control({op:gate,gib:0,hidden:true});
        assert.equal((await page.goto(preview)).status(),200);
        await page.getByLabel('SiteCritter project file',{exact:true}).setInputFiles(file);
        await page.getByRole('button',{name:'Check project',exact:true}).press('Enter');
        await page.getByRole('region',{name:'Project checked'}).waitFor();
        assert.match(await page.getByText('Not eligible to save.',{exact:true}).locator('..').innerText(),block);
        assert.equal(await page.locator('form[action$="/project-draft"]').count(),0);
        assert.deepEqual(await control({op:'project-target-state'}),original);
        await control({op:gate,gib:5,hidden:false});
        assert.equal((await page.goto(preview)).status(),200);
        assert.deepEqual(await control({op:'project-assets'}),{pictures:0,receipts:0});
    }
    await control({op:'project-dns-ready',ready:false});
    await page.getByLabel('SiteCritter project file',{exact:true}).setInputFiles(file);
    await page.getByRole('button',{name:'Check project',exact:true}).press('Enter');
    await page.getByRole('region',{name:'Project checked'}).waitFor();
    assert.match(await page.getByText('Not eligible to save.',{exact:true}).locator('..').innerText(),/target is not ready for a checked release/);
    assert.equal(await page.locator('form[action$="/project-draft"]').count(),0);
    assert.deepEqual(await control({op:'project-target-state'}),original);
    await control({op:'project-dns-ready',ready:true});
    await page.getByLabel('SiteCritter project file',{exact:true}).setInputFiles(file);
    await page.getByRole('button',{name:'Check project',exact:true}).press('Enter');
    const check=page.getByRole('region',{name:'Project checked'});
    await check.waitFor();
    assert.deepEqual((await check.locator('dd').allTextContents()).slice(0,2),['2','2']);
    const saveForm=page.locator('form[action$="/project-draft"]');
    const request={_csrf:await saveForm.locator('[name=_csrf]').inputValue(),receipt:await saveForm.locator('[name=receipt]').inputValue(),project:file};
    const before=await control({op:'project-target-state'});
    await control({op:'project-save-pin',service:0});
    const stopped = await context.request.post(save,{multipart:request,maxRedirects:0});
    assert.equal(stopped.status(),404);
    assert.deepEqual(await control({op:'project-assets'}),{pictures:0,receipts:0});
    await control({op:'project-save-pin',service:13});
    const staleGate = await context.request.post(save,{multipart:request,maxRedirects:0});
    assert.equal(staleGate.status(),409);
    await page.getByLabel('SiteCritter project file',{exact:true}).setInputFiles(file);
    await page.getByRole('button',{name:'Check project',exact:true}).press('Enter');
    await page.getByRole('region',{name:'Project checked'}).waitFor();
    request.receipt = await saveForm.locator('[name=receipt]').inputValue();
    assert.deepEqual(await control({op:'project-target-state'}),before);

    for (const kind of ['receipt','estimate','forum','membership']) {
        assert.equal(await control({op:'project-history',kind}),1);
        const refused=await context.request.post(save,{multipart:request,maxRedirects:0});
        assert.equal(refused.status(),409);
        assert.match(await refused.text(),/target changed/i);
        assert.doesNotMatch(await refused.text(),/Private fixture|visitor@example|private-fixture-member/);
        assert.deepEqual(await control({op:'project-target-state'}),before);
        assert.deepEqual(await control({op:'project-assets'}),{pictures:0,receipts:0});
        assert.equal(await control({op:'project-history',kind,read:true}),1);
        assert.equal(await control({op:'project-history',kind,remove:true}),0);
    }

    await control({op:'project-plan-quota',gib:0});
    const quotaChanged=await context.request.post(save,{multipart:request,maxRedirects:0});
    assert.equal(quotaChanged.status(),409);
    assert.match(await quotaChanged.text(),/image storage allowance is full/);
    assert.deepEqual(await control({op:'project-target-state'}),before);
    assert.deepEqual(await control({op:'project-assets'}),{pictures:0,receipts:0});
    await control({op:'project-plan-quota',gib:5});
    await control({op:'project-dns-ready',ready:false});
    const notPublishable=await context.request.post(save,{multipart:request,maxRedirects:0});
    assert.equal(notPublishable.status(),409);
    assert.match(await notPublishable.text(),/checked website could not verify this draft/);
    assert.deepEqual(await control({op:'project-target-state'}),before);
    assert.deepEqual(await control({op:'project-assets'}),{pictures:0,receipts:0});
    await control({op:'project-dns-ready',ready:true});
    await control({op:'project-managed-conflict',on:true});
    const collision=await context.request.post(save,{multipart:request,maxRedirects:0});
    assert.equal(collision.status(),409);
    assert.match(await collision.text(),/address conflicts with managed content/);
    assert.deepEqual(await control({op:'project-target-state'}),before);
    assert.deepEqual(await control({op:'project-assets'}),{pictures:0,receipts:0});
    await control({op:'project-managed-conflict',on:false});
    for(const op of ['project-second-fault','project-fault']){
        await control({op,on:true});
        const failed=await context.request.post(save,{multipart:request,maxRedirects:0});
        assert.equal(failed.status(),503);
        assert.doesNotMatch(await failed.text(),/synthetic-project/);
        assert.deepEqual(await control({op:'project-target-state'}),before);
        assert.deepEqual(await control({op:'project-pages'}),[]);
        assert.deepEqual(await control({op:'project-assets'}),{pictures:0,receipts:0});
        await control({op,on:false});
    }
    let submitted,retryForWinner;
    if(ready.secondaryOrigin){
        const other=await browser.newContext(); t.after(()=>other.close());
        const second=ready.secondaryOrigin;
        const login=await other.request.get(second+'/login');
        const token=(await login.text()).match(/name="_csrf" value="([a-f0-9]+)"/)?.[1];
        assert.ok(token);
        assert.equal((await other.request.post(second+'/login',{form:{_csrf:token,email:'media-owner@example.test',
            password:'media-fixture-password'},maxRedirects:0})).status(),302);
        const secondPreview=second+'/services/13/builder/project-preview';
        const secondForm=await other.request.get(secondPreview);
        const secondHtml=await secondForm.text();
        const csrf=(secondHtml.match(/name="_csrf" value="([a-f0-9]+)"/)||[])[1];
        const target=(secondHtml.match(/name="target" value="([a-f0-9]+)"/)||[])[1];
        const checked=await other.request.post(secondPreview,{multipart:{_csrf:csrf,target,project:file}});
        assert.equal(checked.status(),200);
        const approval=(await checked.text()).match(/name="receipt"[^>]*value="([a-f0-9]+)"/)?.[1];
        assert.ok(approval&&approval!==request.receipt);
        const secondPayload={_csrf:csrf,receipt:approval,project:file};
        const otherSave=second+'/services/13/builder/project-draft';
        await control({op:'project-hold-target'});
        const both=Promise.all([context.request.post(save,{multipart:request,maxRedirects:0,timeout:16000}),
            other.request.post(otherSave,{multipart:secondPayload,maxRedirects:0,timeout:16000})]);
        void both.catch(()=>{});
        try { assert.equal(await control({op:'project-wait-two'}),true); }
        finally { await control({op:'project-release-target'}); }
        const [first,secondResponse]=await both;
        assert.deepEqual([first.status(),secondResponse.status()].sort(),[303,409]);
        const firstWon=first.status()===303;
        submitted=firstWon?first:secondResponse;
        retryForWinner=firstWon
            ? ()=>context.request.post(save,{multipart:request,maxRedirects:0})
            : ()=>other.request.post(otherSave,{multipart:secondPayload,maxRedirects:0});
    }else{
        retryForWinner=()=>context.request.post(save,{multipart:request,maxRedirects:0});
        submitted=await retryForWinner();
    }
    assert.equal(submitted.status(),303);
    const drafts=await control({op:'project-pages'});
    assert.deepEqual(drafts.map(d=>[d.slug,Number(d.is_homepage),Number(d.is_published)]),[['/reach',0,0],['/',1,0]]);
    const home=drafts[1], reach=drafts[0];
    assert.equal(submitted.headers().location,'/services/13/builder/pages/'+home.id);
    const repeated=await retryForWinner();
    assert.equal(repeated.status(),303);assert.equal(repeated.headers().location,submitted.headers().location);
    assert.deepEqual(await control({op:'project-pages'}),drafts);
    assert.deepEqual(await control({op:'project-assets'}),{pictures:2,receipts:1});

    const previewImage=async (id,label,alt)=>{
        assert.equal((await page.goto(root+'/pages/'+id+'/preview')).status(),200);
        const image=page.locator('img[src*="/builder/project-media/"]').first();await image.waitFor();
        assert.equal(await image.getAttribute('alt'),alt);
        assert.equal(await page.getByRole('link',{name:label}).count(),1);
        await page.waitForFunction(()=>document.querySelector('img[src*="/builder/project-media/"]')?.naturalWidth===1);
        return new URL(await image.getAttribute('src'),origin).pathname;
    };
    const shared=await previewImage(home.id,'Visit our contact page','');
    assert.equal(await previewImage(reach.id,'Back to the homepage','North entrance'),shared);
    const secondPicture=page.getByAltText('Secondary landmark',{exact:true});
    await secondPicture.waitFor();
    const secondPrivate=new URL(await secondPicture.getAttribute('src'),origin).pathname;
    const secondRead=await context.request.get(origin+secondPrivate);
    assert.equal(secondRead.status(),200);
    const secondBytes=await secondRead.body();
    await control({op:'project-save-pin',service:0});
    const retained=await context.request.get(origin+secondPrivate);
    assert.equal(retained.status(),200);
    assert.deepEqual(await retained.body(),secondBytes);
    await control({op:'project-save-pin',service:13});

    assert.notDeepEqual(secondBytes,png);
    const secondEmitted='/media/'+createHash('sha256').update(secondBytes).digest('hex')+'.png';
    assert.notEqual(secondPrivate,shared);
    const emitted='/media/'+createHash('sha256').update(png).digest('hex')+'.png';
    for(const path of ['/','/reach/',emitted,secondEmitted,shared,secondPrivate]) assert.equal((await control({op:'project-public',path})).status,404);

    await page.goto(root+'/releases');
    await page.getByLabel('I approve selecting this reviewed release.').check();
    await page.getByRole('button',{name:'Publish checked release',exact:true}).press('Enter');
    await page.getByRole('status').filter({hasText:'Checked release selected'}).waitFor();
    const publishedHome=await control({op:'project-public',path:'/'});
    const publishedReach=await control({op:'project-public',path:'/reach/'});
    assert.equal(publishedHome.status,200);assert.equal(publishedReach.status,200);
    const homeHtml=Buffer.from(publishedHome.body,'base64').toString('utf8');
    const reachHtml=Buffer.from(publishedReach.body,'base64').toString('utf8');
    assert.match(homeHtml,/href="\/reach\/?">Visit our contact page<\/a>/);
    assert.match(reachHtml,/href="\/">Back to the homepage<\/a>/);
    assert.ok(homeHtml.includes('src="'+emitted+'" alt=""'));
    assert.ok(reachHtml.includes('src="'+emitted+'" alt="North entrance"'));
    assert.ok(reachHtml.includes('src="'+secondEmitted+'" alt="Secondary landmark"'));
    const secondPublished=await control({op:'project-public',path:secondEmitted});
    assert.equal(secondPublished.status,200);
    assert.deepEqual(Buffer.from(secondPublished.body,'base64'),secondBytes);
    assert.ok(!(homeHtml+reachHtml).includes(shared));
    const canonical=await control({op:'project-public',path:'/reach'});
    assert.equal(canonical.status,308);
    assert.equal(canonical.headers.Location,'https://fresh-project.example.invalid/reach/');
    const picture=await control({op:'project-public',path:emitted});
    assert.equal(picture.status,200);
    assert.deepEqual(Buffer.from(picture.body,'base64'),png);
    assert.equal((await control({op:'project-public',path:shared})).status,404);
    assert.deepEqual(await control({op:'project-assets'}),{pictures:2,receipts:1});
    const privateBytes=await control({op:'project-private-usage'});
    assert.equal(privateBytes,png.length+secondBytes.length,'Three placements use exactly two stored binaries');
    await control({op:'project-plan-quota',gib:1});
    await control({op:'project-public-near-quota',remaining:png.length});
    const media=origin+'/services/13/media';
    const mediaScreen=await context.request.get(media);
    assert.equal(mediaScreen.status(),200);
    const mediaToken=(await mediaScreen.text()).match(/name="_csrf" value="([a-f0-9]+)"/)?.[1];
    assert.ok(mediaToken);
    const nativeImage={name:'Proposed normal image.png',mimeType:'image/png',buffer:png};
    const inventory=await control({op:'project-target-state'});
    const postMedia=()=>context.request.post(media,{multipart:{_csrf:mediaToken,alt_text:'New synthetic image',asset:nativeImage},maxRedirects:0});
    const tooFull=await postMedia();
    assert.equal(tooFull.status(),422);
    assert.match(await tooFull.text(),/image storage allowance is full/);
    assert.deepEqual(await control({op:'project-target-state'}),inventory);
    assert.equal(await control({op:'project-private-usage'}),privateBytes);
    await control({op:'project-hide-private-storage',hidden:true});
    assert.equal((await postMedia()).status(),503,'An existing private project receipt cannot be treated as zero when storage disappears');
    await control({op:'project-hide-private-storage',hidden:false});
    assert.deepEqual(await control({op:'project-target-state'}),inventory);
    assert.equal(await control({op:'project-private-usage'}),privateBytes);
    await control({op:'project-public-near-quota',remaining:png.length+privateBytes});
    assert.equal((await postMedia()).status(),303,'One new ordinary image fits the exact combined private/public byte boundary');
    assert.equal(await control({op:'project-private-usage'}),privateBytes);
    assert.equal((await control({op:'state'})).assets.filter(x=>Number(x.website_id)===23).length,2);


});
