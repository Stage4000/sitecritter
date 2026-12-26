import assert from 'node:assert/strict';
import {test} from 'node:test';
import {environment, fits} from './media-workspace-environment.mjs';

const path = '/services/10/articles';
const importPath = path + '/import-source';
const jsonFile = buffer => ({name:'article-source.json', mimeType:'application/json', buffer});
const articleSource = content => JSON.stringify({
    schema:'sitecritter.article', version:1, revision:3, image_files_included:false, publication_state_included:false,
    content:{title:'Copied title', slug:'source-url', summary:'', body:'Copied text', seo_title:'', seo_description:'',
        author_name:'', category:'', asset_id:null, alt_text:'', ...content},
});

test('portable Blog source opens unsaved in the native editor and makes a separate draft only after Save', {timeout:40000}, async t => {
    const {page, context, control, origin, csrf} = await environment(t,{
        javaScriptEnabled:false, viewport:{width:320,height:760},
    });
    const photo = await control({op:'seed',service:10,name:'Owner’s source photo.png'});
    const token = await csrf();
    const native = await context.request.post(origin + path + '/new', {form:{
        _csrf:token, revision:'0', title:'Portable original article', slug:'original-article-url',
        summary:'A summary from the existing article', author_name:'Example author', category:'Field notes', seo_title:'Original search title',
        seo_description:'Original search description', asset_id:String(photo.id), alt_text:'Original cover description', body_mode:'structured',
        'body_blocks[0][type]':'h2','body_blocks[0][text]':'An original heading',
        'body_blocks[1][type]':'ol','body_blocks[1][text]':'First durable item\nSecond durable item',
        'body_blocks[2][type]':'image','body_blocks[2][asset_id]':String(photo.id),'body_blocks[2][alt_text]':'Original inline photo text',
        'body_blocks[2][caption]':'Original inline caption',
        'body_blocks[3][type]':'paragraph','body_blocks[3][text]':'<script>Not executable markup</script>',
    },maxRedirects:0});
    assert.equal(native.status(),302,(await native.text()).slice(0,250));
    const originalLocation=native.headers().location;
    assert.match(originalLocation,/^\/services\/10\/articles\/[1-9]\d*$/);
    const sourceUrl=origin+originalLocation+'/download?format=json';
    const original=await context.request.get(sourceUrl);
    assert.equal(original.status(),200);
    const source=await original.body();
    const exported=JSON.parse(source.toString('utf8'));
    assert.equal(exported.content.asset_id,photo.id);
    assert.equal(exported.content.body.blocks[2].asset_id,photo.id);
    const before=await control({op:'state'});
    const listBefore=await context.request.get(origin+path);
    assert.equal(listBefore.status(),200);
    const countLinks = html => new Set([...html.matchAll(/href="(\/services\/10\/articles\/[1-9]\d*)"/g)].map(m=>m[1])).size;
    assert.equal(countLinks(await listBefore.text()),1);

    await page.goto(origin+path);
    const opener=page.getByText('Import draft',{exact:true});
    await opener.focus(); await opener.press('Enter');
    await page.getByText('Open a saved article source as a new draft.',{exact:true}).waitFor();
    await page.getByLabel('SiteCritter article source file').setInputFiles(jsonFile(source));
    await page.getByLabel('Destination article web address ending').fill('private-reviewed-copy');
    const submit=page.getByRole('button',{name:'Open in new draft editor',exact:true});
    await submit.focus();
    const [preview]=await Promise.all([
        page.waitForResponse(r=>new URL(r.url()).pathname===importPath && r.request().method()==='POST'),
        submit.press('Enter'),
    ]);
    assert.equal(preview.status(),200);
    assert.match(preview.headers()['cache-control'],/private, no-store/);
    await page.getByText('Unsaved import from a SiteCritter article source.',{exact:true}).waitFor();
    await page.getByText('Photos and their descriptions were omitted (2).',{exact:false}).waitFor();
    assert.equal(await page.getByLabel('Article title').inputValue(),'Portable original article');
    assert.equal(await page.locator('[name="slug"]').inputValue(),'private-reviewed-copy');
    assert.equal(await page.locator('[name="asset_id"]').inputValue(),'');
    assert.ok(await page.locator('.site-navigation [aria-current="location"][href="/services/10/articles"]').count() > 0);
    assert.equal(await page.locator('#article-saved-topics option[value="Field notes"]').count(),1);
    assert.equal(await page.locator('[name="asset_id"] option').filter({hasText:'Owner’s source photo.png'}).count(),1);
    assert.equal(await page.locator('[name="body_blocks[0][text]"]').inputValue(),'An original heading');
    assert.equal(await page.locator('[name="body_blocks[1][text]"]').inputValue(),'First durable item\nSecond durable item');
    assert.equal(await page.locator('[name="body_blocks[2][text]"]').inputValue(),'<script>Not executable markup</script>');
    assert.equal(await page.locator('[name^="body_blocks"][name$="[asset_id]"]').count(),0);
    assert.equal(await page.locator('script').filter({hasText:'Not executable markup'}).count(),0);
    assert.equal(countLinks(await (await context.request.get(origin+path)).text()),1);
    assert.deepEqual(await (await context.request.get(sourceUrl)).body(),source);
    assert.deepEqual(await control({op:'state'}),before);
    await fits(page);

    const save=page.getByRole('button',{name:'Save draft',exact:true});
    await save.focus();
    const [saved]=await Promise.all([
        page.waitForResponse(r=>new URL(r.url()).pathname===path+'/new' && r.request().method()==='POST'),
        save.press('Enter'),
    ]);
    assert.equal(saved.status(),302);
    const location=saved.headers().location;
    assert.match(location,/^\/services\/10\/articles\/[1-9]\d*$/);
    assert.notEqual(location,originalLocation);
    const copied=await (await context.request.get(origin+location+'/download?format=json')).json();
    assert.equal(copied.revision,1);
    assert.equal(copied.content.slug,'private-reviewed-copy');
    assert.equal(copied.content.asset_id,null);
    assert.equal(copied.content.alt_text,'');
    assert.deepEqual(copied.content.body.blocks,exported.content.body.blocks.filter(b=>b.type!=='image'));
    assert.equal(copied.content.summary,exported.content.summary);
    assert.equal(copied.content.seo_title,exported.content.seo_title);
    assert.deepEqual(await (await context.request.get(sourceUrl)).body(),source);
    assert.equal(countLinks(await (await context.request.get(origin+path)).text()),2);
    assert.deepEqual((await control({op:'state'})).published,before.published);
});

test('portable Blog import rejects invalid source, destination and authority without writing', {timeout:35000}, async t => {
    const {context, control, origin, csrf, login} = await environment(t);
    const token=await csrf(), before=await control({op:'state'});
    const send=(buffer,slug='reviewed-destination',auth=token,target=importPath)=>context.request.post(origin+target,{
        multipart:{_csrf:auth,destination_slug:slug,article_source:jsonFile(Buffer.from(buffer))},maxRedirects:0,
    });
    const good=articleSource({});
    const unknown=JSON.stringify({...JSON.parse(good),version:2});
    const forged=JSON.stringify({...JSON.parse(good),publication_state_included:true});
    for (const [data,slug] of [[unknown,'valid-slug'],[forged,'valid-slug'],['<html>not a source</html>','valid-slug'],
        ['x'.repeat(131073),'valid-slug'],[good,'../foreign'],[good,'other site']]) {
        const response=await send(data,slug);
        assert.equal(response.status(),422);
        assert.match(await response.text(),/Nothing was saved or published/);
        assert.match(response.headers()['cache-control'],/private, no-store/);
    }
    assert.equal((await send(good,'valid-slug','invalid-csrf')).status(),403);
    assert.equal((await send(good,'valid-slug',token,'/services/12/articles/import-source')).status(),404);
    await login('media-admin@example.test');
    assert.equal((await send(good,'valid-slug')).status(),403);
    await context.clearCookies();
    assert.equal((await send(good,'valid-slug')).status(),302);
    assert.deepEqual(await control({op:'state'}),before);
});

for(const theme of ['light','dark']) test('Native article source chooser retains a readable selected filename at enlarged text '+theme,{timeout:45000},async t=>{
    const {page,context,control,origin,csrf}=await environment(t,{
        javaScriptEnabled:false,viewport:{width:320,height:950},colorScheme:theme,
    });
    // File chooser interception is subscribed asynchronously by Playwright.
    // Keep it registered before navigation so the first native Space press
    // cannot race the browser's interception acknowledgement.
    const chooserEvents=[];
    page.on('filechooser',chooser=>chooserEvents.push(chooser));
    const token=await csrf();
    const seeded=await context.request.post(origin+path+'/new',{form:{
        _csrf:token,revision:'0',title:'Synthetic original article',slug:'synthetic-original',
        summary:'Synthetic summary',author_name:'Example author',category:'Field notes',seo_title:'',seo_description:'',asset_id:'',alt_text:'',body_mode:'structured',
        'body_blocks[0][type]':'paragraph','body_blocks[0][text]':'This existing draft must never be replaced.',
    },maxRedirects:0});
    assert.equal(seeded.status(),302);
    const originalUrl=origin+seeded.headers().location+'/download?format=json';
    const original=await (await context.request.get(originalUrl)).body();
    const before=await control({op:'state'});
    // An actual missing-file rejection. Mount its exact response for the
    // no-JavaScript review; no actual article source is uploaded or imported.
    const rejected=await context.request.post(origin+importPath,{form:{
        _csrf:token,destination_slug:'copied-planning-guide',
    },maxRedirects:0});
    assert.equal(rejected.status(),422);
    assert.match(rejected.headers()['cache-control'],/private, no-store/);
    assert.match(await rejected.text(),/Nothing was saved or published/);
    assert.deepEqual(await control({op:'state'}),before);
    const methods=[];page.on('request',request=>methods.push(request.method()));
    const audit=async(label)=>{
        const form=page.locator('form[action$="/import-source"]');
        const file=form.getByLabel('SiteCritter article source file',{exact:true});
        const slug=form.getByLabel('Destination article web address ending',{exact:true});
        assert.equal(await form.getAttribute('enctype'),'multipart/form-data');
        assert.equal(await form.getAttribute('method'),'post');
        assert.equal(await form.getAttribute('action'),importPath);
        assert.equal(await file.getAttribute('accept'),'.json,application/json');
        assert.equal(await file.getAttribute('required'),'');
        assert.equal(await file.evaluate(el=>el.validity.valueMissing),true);
        assert.equal(await slug.inputValue(),label==='recovery'?'copied-planning-guide':'');
        if(label==='library') await slug.fill('copied-planning-guide');
        await page.setViewportSize({width:320,height:950});
        await page.evaluate(()=>document.documentElement.style.fontSize='200%');
        for(let i=0;i<100&&!await file.evaluate(el=>el===document.activeElement);i++)await page.keyboard.press('Tab');
        assert.ok(await file.evaluate(el=>el===document.activeElement),'native tab order reaches the chooser');
        const chooserCount=chooserEvents.length;
        const [chooser]=await Promise.all([page.waitForEvent('filechooser'),page.keyboard.press('Space')]);
        assert.equal(chooserEvents.length,chooserCount+1);
        assert.equal(chooserEvents.at(-1),chooser);
        await chooser.setFiles({name:'draft.json',mimeType:'application/json',buffer:Buffer.from('{}')});
        assert.equal(await file.evaluate(el=>el.files[0].name),'draft.json');
        assert.equal(await file.evaluate(el=>el.validity.valueMissing),false);
        for(const [width,scale,stacked] of [[320,200,true],[390,200,true],[768,200,false],[1024,200,true],[1280,200,false],
            [320,100,false],[390,100,false],[768,100,false],[1280,100,false]]){
            await page.setViewportSize({width,height:950});
            await page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
            const geometry=await form.evaluate(form=>{
                const file=form.querySelector('input[type=file]'),button=getComputedStyle(file,'::file-selector-button');
                const bounds=form.getBoundingClientRect(),words=[],walker=document.createTreeWalker(form,NodeFilter.SHOW_TEXT);
                while(walker.nextNode()){
                    const node=walker.currentNode,el=node.parentElement;
                    if(!el?.getClientRects().length||el.closest('.visually-hidden,script,style'))continue;
                    for(const match of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                        const range=document.createRange();
                        range.setStart(node,match.index);range.setEnd(node,match.index+match[0].length);
                        const rects=[...range.getClientRects()];
                        if(new Set(rects.map(r=>Math.round(r.top))).size>1||rects.some(r=>r.left<bounds.left-1||r.right>bounds.right+1))words.push(match[0]);
                    }
                }
                return{width:file.clientWidth,scroll:file.scrollWidth,display:button.display,height:file.clientHeight,font:parseFloat(button.fontSize),
                    page:document.documentElement.scrollWidth,words};
            });
            const hint=theme+' '+label+' '+width+'/'+scale;
            assert.ok(geometry.scroll<=geometry.width,hint+' selected short filename fits intact: '+geometry.scroll+'/'+geometry.width);
            assert.equal(geometry.display,stacked?'block':'inline-block',hint+' native chooser layout');
            assert.equal(geometry.font,scale===200?32:16,hint+' full native type');
            assert.ok(geometry.page<=width,hint+' viewport fits');
            assert.deepEqual(geometry.words,[],hint+' ordinary form text fits');
            assert.ok(scale===200?geometry.height>=44:geometry.height>=32&&geometry.height<=44,hint+' preserved native control height');
            assert.equal(await file.evaluate(el=>el.files[0].name),'draft.json');
            assert.equal(await slug.inputValue(),'copied-planning-guide');
            assert.ok(await form.getByRole('button',{name:'Open in new draft editor',exact:true}).isEnabled());
        }
        // Reset the native choice without touching the typed address or saving.
        await file.setInputFiles([]);
        assert.equal(await file.evaluate(el=>el.validity.valueMissing),true);
        assert.equal(await slug.inputValue(),'copied-planning-guide');
        assert.deepEqual(await control({op:'state'}),before);
    };
    await page.goto(origin+path);await page.waitForLoadState('load');
    const opener=page.getByText('Import draft',{exact:true});
    await opener.press('Enter');await page.getByText('Open a saved article source as a new draft.',{exact:true}).waitFor();
    await audit('library');
    await page.route(origin+importPath,route=>route.fulfill({response:rejected}));
    assert.equal((await page.goto(origin+importPath)).status(),422);
    await page.waitForLoadState('load');
    await page.getByRole('heading',{name:'Open an article source',exact:true}).waitFor();
    assert.match(await page.getByRole('alert').innerText(),/Nothing was saved or published/);
    await audit('recovery');
    await page.unroute(origin+importPath);
    const back=page.getByRole('link',{name:'Back to saved drafts',exact:true});
    assert.equal(await back.getAttribute('href'),path);
    await back.press('Enter');await page.waitForURL(origin+path);
    assert.deepEqual(await (await context.request.get(originalUrl)).body(),original);
    assert.deepEqual(await control({op:'state'}),before);
    assert.equal(chooserEvents.length,2,'exactly one native file chooser per Space press');
    assert.ok(methods.every(method=>method==='GET'),'browser chooser and recovery navigation do not submit or upload');
});
