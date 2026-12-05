import {test} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {fileURLToPath,pathToFileURL} from 'node:url';
import {resolve} from 'node:path';

const root=fileURLToPath(new URL('../../',import.meta.url));
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');

test('new Bootstrap designs mix on one saved page without changing unrelated blocks',async t=>{
 const php=`
  require 'tests/bootstrap.php';
  require 'tests/Support/BuilderSectionLibraryFixture.php';
  $fixture=new Tests\\Support\\BuilderSectionLibraryFixture();
  try {
   $variants=[
    ['type'=>'content','heading'=>'Architecture notes','body'=>'A project narrative with enough text to report our design intent.','style'=>['layout'=>'margin-notes']],
    ['type'=>'testimonials','heading'=>'Casebook','quotes'=>[['quote'=>'Representative synthetic review.','name'=>'Sample client','role'=>'Sample role'],['quote'=>'Another review.','name'=>'Reviewer 2'],['quote'=>'One further review.','name'=>'Reviewer 3']],'style'=>['layout'=>'quote-casebook']],
    ['type'=>'features','heading'=>'Workshop outcomes','items'=>['The main outcome','First track','Second track'],'style'=>['layout'=>'workshop-board']],
    ['type'=>'features','heading'=>'Ordinary features','items'=>['An unrelated list item']],
   ];
   $id=$fixture->source->source->homePageId;
   $fixture->app->builder()->saveDraft(1,10,$id,['title'=>'Mixed structures','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','block_stack_json'=>json_encode($variants,JSON_THROW_ON_ERROR)],1);
   $html=$fixture->app->builder()->previewHtml(1,10,$id);
   $withType=App\\Services\\BuilderCatalogGrid::decorate('<div class="builder-block-copy"><h2 data-text-style="heading">Heading</h2><div class="content-copy" data-text-style="body">Body</div></div>','content','margin-notes');
   if(!str_contains($withType,'class="col-md-4" data-text-style="heading"')||!str_contains($withType,'class="content-copy col-md-8" data-text-style="body"')) throw new RuntimeException('Lost text style');
   echo json_encode($html,JSON_THROW_ON_ERROR);
  } finally {$fixture->close();}
 `;
 const html=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',['-r',php],{cwd:root,encoding:'utf8'}));
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});
 t.after(()=>browser.close());
 for(const width of [320,1200]){
  const context=await browser.newContext({viewport:{width,height:900},javaScriptEnabled:false});
  try {
   await context.route('**/*',route=>route.abort());
   const page=await context.newPage();
   await page.setContent(html);
   assert.deepEqual(await page.locator('[data-builder-block]').evaluateAll(blocks=>blocks.map(b=>b.dataset.layout)),['margin-notes','quote-casebook','workshop-board','stacked']);
   assert.equal(await page.locator('[data-builder-bootstrap-grid]').count(),3);
   const metrics=await page.evaluate(()=>{
     const box=e=>{const r=e.getBoundingClientRect();return {width:r.width,left:r.left,top:r.top};};
     const notes=document.querySelector('[data-layout="margin-notes"]');
     const quotes=document.querySelector('[data-layout="quote-casebook"]');
     const board=document.querySelector('[data-layout="workshop-board"]');
     return {fits:document.documentElement.scrollWidth<=innerWidth,
             noteTitle:box(notes.querySelector('h2')),noteText:box(notes.querySelector('.content-copy')),
             notesBorder:getComputedStyle(notes.querySelector('.content-copy')).borderInlineStartWidth,
             quoteLead:box(quotes.querySelector('figure:first-child blockquote')),quoteByline:box(quotes.querySelector('figure:first-child figcaption')),
             firstModule:box(board.querySelector('li:first-child')),secondModule:box(board.querySelector('li:nth-child(2)')),
             thirdModule:box(board.querySelector('li:nth-child(3)')),normal:document.querySelector('[data-layout="stacked"] ul').hasAttribute('data-builder-bootstrap-grid')};
   });
   assert.equal(metrics.fits,true);
   assert.equal(metrics.normal,false);
   assert.equal(metrics.noteTitle.left<metrics.noteText.left,width===1200);
   assert.equal(metrics.notesBorder,width===1200?'1px':'0px');
   assert.equal(metrics.quoteLead.left<metrics.quoteByline.left,width===1200);
   assert.equal(metrics.firstModule.width>metrics.secondModule.width,width===1200);
   assert.equal(metrics.secondModule.top===metrics.thirdModule.top,width===1200);
  } finally {await context.close();}
 }
});
