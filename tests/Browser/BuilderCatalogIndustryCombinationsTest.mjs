import {test} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {fileURLToPath,pathToFileURL} from 'node:url';
import {resolve} from 'node:path';

const root=fileURLToPath(new URL('../../',import.meta.url));
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');

test('four industry designs work together in a checked Builder release', async t=>{
 const php=`
   require 'tests/bootstrap.php';
   require 'tests/Support/BuilderSectionLibraryFixture.php';
   $fixture=new Tests\\Support\\BuilderSectionLibraryFixture();
   try {
    $variants=[
     ['type'=>'form','heading'=>'Plan your stay','intro'=>'Tell us your dates and group size.','enabled'=>true,'collect_phone'=>false,'style'=>['layout'=>'inquiry-sheet']],
     ['type'=>'cards','heading'=>'Local partners','items'=>[['heading'=>'Anchor partner','body'=>'Introduce the local lead.'],['heading'=>'Supporting partner','body'=>'Describe their role.'],['heading'=>'Local resource','body'=>'Point to next steps.']],'style'=>['layout'=>'partner-spotlight']],
     ['type'=>'gallery','heading'=>'Archive photographs','items'=>['https://images.example.test/cover.png','https://images.example.test/detail-one.png','https://images.example.test/detail-two.png'],'style'=>['layout'=>'archive-storyboard']],
     ['type'=>'process','heading'=>'Preparation briefing','steps'=>[['heading'=>'First','body'=>'First point.'],['heading'=>'Second','body'=>'Second point.'],['heading'=>'Third','body'=>'Third point.'],['heading'=>'Fourth','body'=>'Fourth point.']],'style'=>['layout'=>'briefing-ribbon']],
     ['type'=>'gallery','heading'=>'Ordinary photographs','items'=>['https://images.example.test/cover.png','https://images.example.test/detail-one.png']],
    ];
    $id=$fixture->source->source->homePageId;
    $builder=$fixture->app->builder();
    $builder->saveDraft(1,10,$id,['title'=>'Mixed block arrangements','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','block_stack_json'=>json_encode($variants,JSON_THROW_ON_ERROR)],1);
    $preview=$builder->previewHtml(1,10,$id);
    $checked=$builder->buildWebsiteRelease(1,10,'https://site.customer-1.invalid','');
    App\\Services\\BuilderReleaseAssets::verify($checked);
    echo json_encode(['preview'=>$preview,'published'=>$checked['files']['index.html']],JSON_THROW_ON_ERROR);
   } finally {$fixture->close();}
 `;
 const {preview,published}=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',['-r',php],{cwd:root,encoding:'utf8'}));
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});
 t.after(()=>browser.close());
 const pixel=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aFMMACgAAAABJRU5ErkJggg==','base64');
 for(const width of [320,768,1200]){
  const context=await browser.newContext({viewport:{width,height:900},javaScriptEnabled:false});
  try {
   await context.route('**/*',route=>new URL(route.request().url()).origin==='https://images.example.test'
    ? route.fulfill({contentType:'image/png',body:pixel}) : route.abort());
   const page=await context.newPage();
   for(const [html,live] of [[preview,false],[published,true]]){
    await page.setContent(html);
    const layouts=page.locator('[data-builder-block]');
    assert.deepEqual(await layouts.evaluateAll(blocks=>blocks.map(b=>b.dataset.layout)),
        ['inquiry-sheet','partner-spotlight','archive-storyboard','briefing-ribbon','stacked']);
    assert.equal(await page.locator('[data-builder-bootstrap-grid]').count(),4);
    const form=layouts.nth(0).locator('.contact-form');
    assert.equal(await form.locator('[name=phone]').count(),0);
    assert.equal(await form.locator('[name=message]').getAttribute('required'),'');
    assert.equal(await form.evaluate(el=>el.tagName),live?'FORM':'DIV');
    assert.equal(await form.locator('button').isDisabled(),!live);
    const m=await page.evaluate(()=>{
     const box=e=>{const r=e.getBoundingClientRect();return {x:r.x,y:r.y,w:r.width,h:r.height};};
     const boxes=(key,child)=>Array.from(document.querySelectorAll('[data-layout="'+key+'"] '+child)).map(box);
     return {fits:document.documentElement.scrollWidth<=innerWidth,
        fields:boxes('inquiry-sheet','.contact-form label'),partners:boxes('partner-spotlight','.builder-entry'),
        gallery:boxes('archive-storyboard','.gallery-card'),briefing:boxes('briefing-ribbon','.builder-entry'),
        normal:document.querySelector('[data-layout="stacked"] .gallery-grid').hasAttribute('data-builder-bootstrap-grid')};
    });
    const wide=width>=768;
    assert.equal(m.fits,true);
    assert.equal(m.normal,false);
    assert.equal(m.fields[0].y===m.fields[1].y,wide);
    assert.equal(m.fields[2].w>m.fields[0].w,wide);
    assert.equal(m.partners[0].y===m.partners[1].y,wide);
    assert.equal(m.partners[0].x<m.partners[1].x,wide);
    assert.equal(m.partners[0].y+m.partners[0].h>m.partners[2].y,wide);
    assert.equal(m.gallery[0].h>m.gallery[1].h,wide);
    assert.equal(m.gallery[0].y===m.gallery[1].y,wide);
    assert.equal(m.briefing[0].y===m.briefing[3].y,wide);
   }
  } finally {await context.close();}
 }
});
