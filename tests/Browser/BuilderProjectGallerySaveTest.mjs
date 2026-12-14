import assert from 'node:assert/strict';
import {test} from 'node:test';
import {environment,png,webp} from './media-workspace-environment.mjs';

test('native Gallery keeps owned images and duplicate placements ordered when copied to a private draft',{timeout:45000},async t=>{
    const {page,context,control,origin,upload}=await environment(t,{viewport:{width:390,height:950},javaScriptEnabled:false});
    await control({op:'project-setup'});
    assert.equal((await upload({name:'Trail entrance.png'})).status(),303);
    assert.equal((await upload({name:'Trail viewpoint.webp',mimeType:'image/webp',bytes:webp})).status(),303);
    const archive=Buffer.from(await control({op:'project-native-gallery-package'}),'base64');
    await control({op:'project-checked'});
    const root=origin+'/services/13/builder';
    await page.goto(root+'/project-preview');
    const file={name:'native-gallery.sitecritter',mimeType:'application/zip',buffer:archive};
    await page.getByLabel('SiteCritter project file',{exact:true}).setInputFiles(file);
    await page.getByRole('button',{name:'Check project',exact:true}).press('Enter');
    const form=page.locator('form[action$="/project-draft"]');
    await form.waitFor();
    const csrf=await form.locator('[name=_csrf]').inputValue();
    const receipt=await form.locator('[name=receipt]').inputValue();
    const saved=await context.request.post(root+'/project-draft',{multipart:{_csrf:csrf,receipt,project:file},maxRedirects:0});
    assert.equal(saved.status(),303,await saved.text());
    const editor=saved.headers().location;
    await page.goto(origin+editor);
    const stack=JSON.parse(await page.locator('[name=block_stack_json]').inputValue());
    const gallery=stack.find(block=>block.type==='gallery');
    assert.equal(gallery.heading,'From the trail');
    assert.deepEqual(gallery.photo_settings,[
        {alt:'A view across the hills',caption:'From the first overlook',focus:[15,75]},
        null,
        {alt:'',caption:'The same view at sunset',focus:[80,10]},
    ]);
    assert.equal(gallery.items.length,3);
    assert.equal(gallery.items[0],gallery.items[2]);
    assert.notEqual(gallery.items[0],gallery.items[1]);
    assert.ok(gallery.items.every(path=>path.startsWith('/services/13/builder/project-media/')));
    for (const [path,data] of [[gallery.items[0],webp],[gallery.items[1],png]]) {
        const image=await context.request.get(origin+path);
        assert.equal(image.status(),200);
        assert.deepEqual(await image.body(),data);
        assert.equal((await control({op:'project-public',path})).status,404);
    }
    gallery.heading='From the trail, edited';
    await page.locator('[name=block_stack_json]').evaluate((field,value)=>{field.value=value;},JSON.stringify(stack));
    const [updated]=await Promise.all([page.waitForResponse(r=>r.url()===origin+editor && r.request().method()==='POST'),
        page.locator('#builder-save-button').press('Enter')]);
    assert.ok([302,303].includes(updated.status()));
    assert.equal((await page.goto(origin+editor+'/preview')).status(),200);
    await page.getByText('From the trail, edited',{exact:true}).waitFor();
    assert.deepEqual(await page.locator('.gallery-caption').allTextContents(),['From the first overlook','The same view at sunset']);
    assert.equal(await page.locator('.gallery-card img').first().getAttribute('alt'),'A view across the hills');
    assert.equal(await page.locator('.gallery-card img').last().getAttribute('alt'),'');
    assert.deepEqual(await page.locator('img[src*="/builder/project-media/"]').evaluateAll(images=>images.map(i=>new URL(i.src).pathname)),
        gallery.items);
    assert.deepEqual(await control({op:'project-legacy-publish-attempt'}),{
        published:false,notice:'Private project pictures require checked publication. Restore the checked release binding.',
    });
    assert.deepEqual(await control({op:'project-assets'}),{pictures:2,receipts:1});
    assert.equal((await control({op:'project-target-state'})).releases,0);
    assert.equal((await control({op:'project-public',path:'/'})).status,404);
    await page.goto(root+'/releases');
    await page.getByLabel('I approve selecting this reviewed release.').check();
    await page.getByRole('button',{name:'Publish checked release',exact:true}).press('Enter');
    await page.getByRole('status').filter({hasText:'Checked release selected'}).waitFor();
    const released=await control({op:'project-public',path:'/'});
    assert.equal(released.status,200);
    const html=Buffer.from(released.body,'base64').toString('utf8');
    assert.ok(html.includes('object-position:15% 75%') && html.includes('object-position:80% 10%'));
    assert.ok(html.includes('From the first overlook') && html.includes('The same view at sunset'));
    assert.ok(!html.includes('/builder/project-media/'));
    const paths=[...html.matchAll(/src="(\/media\/[a-f0-9]{64}\.(?:png|webp))"/g)].map(m=>m[1]);
    assert.equal(paths.length,3);
    assert.equal(paths[0],paths[2]);
    assert.notEqual(paths[0],paths[1]);
    for (const [path,data] of [[paths[0],webp],[paths[1],png]]) {
        const image=await control({op:'project-public',path});
        assert.equal(image.status,200);
        assert.deepEqual(Buffer.from(image.body,'base64'),data);
    }
});
