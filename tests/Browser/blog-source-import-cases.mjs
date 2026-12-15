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
