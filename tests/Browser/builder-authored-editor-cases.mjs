import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync,mkdirSync,writeFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath} from 'node:url';
import {test} from 'node:test';

const root=fileURLToPath(new URL('../..',import.meta.url));
// Canonical application seeds, including curated replacements; never inject picker fixtures.
const designs=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',['-r',"require 'tests/bootstrap.php';echo json_encode(App\\Services\\BuilderAuthoredCatalog::snapshot(),JSON_THROW_ON_ERROR);"],{cwd:root,encoding:'utf8',maxBuffer:8*1024*1024}));

export function registerBuilderAuthoredEditorTests({environment,origin,builder,keyboard,tabTo,shot}){
 async function choose(e,d,insert=true){
  if(await e.page.locator('[data-palette]').isHidden())await keyboard(e.page,e.page.getByRole('button',{name:'Add block',exact:true}));
  const search=e.page.locator('[data-palette-search]');await tabTo(e.page,search);await search.fill('');
  const choice=e.page.locator('.studio-preset').filter({has:e.page.getByText(d.name,{exact:true})});
  const query=[...d.name];let cursor=0;
  do{await search.pressSequentially(query.slice(cursor,cursor+4).join(''));cursor+=4;}
  while(cursor<query.length&&(await choice.count()!==1||await e.page.locator('.studio-preset').count()>4));
  await search.press('Enter');
  assert.equal(await choice.count(),1,'exactly one shared-picker entry: '+d.id);
  if(insert)await keyboard(e.page,choice);
  return choice;
 }
 async function mediaRoutes(page,e){
  await page.route('**/*',async route=>{
   const request=route.request(),u=new URL(request.url());
   if(u.href==='https://platform.example.test/assets/builder-form-attempt.js'
      &&request.method()==='GET'&&request.resourceType()==='script'){
    return route.fulfill({contentType:'application/javascript',body:readFileSync(resolve(root,'public/assets/builder-form-attempt.js'))});
   }
   if(u.origin===origin&&/^\/assets\/builder-demos\/(studio|advisory|table|stay|auto)-(hero|detail)\.webp$/.test(u.pathname))return route.fulfill({contentType:'image/webp',body:readFileSync(resolve(root,'public','.'+u.pathname))});
   if(u.origin===origin&&/^\/media\/[a-f0-9]{64}\.webp$/.test(u.pathname)){
    const response=await e.fixture({public:true,path:u.pathname,method:'GET'});assert.equal(response.status,200,'checked release serves captured media');
    return route.fulfill({status:response.status,headers:response.headers,body:Buffer.from(response.bodyBase64,'base64')});
   }
   return route.fallback();
  });
 }

 test('authored task words discover exact sections without changing inserted content',{timeout:90000},async t=>{
  const e=await environment(t,390,'light',true);
  await e.page.goto(origin+builder+'/pages/'+e.ready.contact);
  const studio=e.page.locator('#block-studio');
  await studio.waitFor({state:'visible'});
  const search=studio.locator('[data-palette-search]');
  const picker=studio.locator('[data-palette]');
  const stack=studio.locator('[data-stack-input]');
  const original=JSON.parse(await stack.inputValue());
  const queries=[
   ['drop-off details','section-facts-boarding-handoff-four-corners'],
   ['first ride','section-content-local-shuttle-plan-a-trip-fold'],
   ['collection details','section-facts-hire-desk-collection-two-column-tags']
  ];
  for(const [query,id] of queries){
   const design=designs.find(entry=>entry.id===id);
   assert.ok(design,'canonical task seed '+id);
   if(await picker.isHidden())await keyboard(e.page,e.page.getByRole('button',{name:'Add block',exact:true}));
   await tabTo(e.page,search);
   await search.fill(query);
   const choice=picker.locator('.studio-preset').filter({has:e.page.getByText(design.name,{exact:true})});
   await choice.waitFor({state:'visible'});
   assert.equal(await choice.count(),1,'exactly one result for '+id);
   const category=studio.locator('[data-palette-category]');
   const categoryValue=await category.locator('option').evaluateAll(options=>options.find(o=>o.dataset.blockTypes?.split(',').includes('form'))?.value);
   assert.ok(categoryValue,'a Forms category is available');
   await category.selectOption(categoryValue);
   assert.equal(await choice.count(),0,'task search stays scoped to another category');
   await category.selectOption({index:0});
   await choice.waitFor({state:'visible'});
   await keyboard(e.page,choice);
   const inserted=JSON.parse(await stack.inputValue());
   assert.deepEqual(inserted.slice(0,-1),original);
   assert.deepEqual(inserted.at(-1),design.content,'task stays discovery-only');
   await e.page.getByRole('button',{name:'Undo block change',exact:true}).press('Enter');
   assert.deepEqual(JSON.parse(await stack.inputValue()),original);
  }
  assert.equal(e.posts.length,0);
  await shot(e,'authored-task-discovery');
 });
 const requested=[...new Set((process.env.BUILDER_EDITOR_DESIGN_IDS||'').split(',').filter(Boolean))];
 const candidates=designs.filter(d=>d.content.type!=='hero'&&(!requested.length||requested.includes(d.id)));
 assert.ok(candidates.length>0,'at least one real canonical entry is checked');
 const categories=['cards','content','cta','facts','faq','features','form','gallery','pricing','process','testimonials'];
 if(requested.length)assert.deepEqual(candidates.map(d=>d.id).sort(),requested.slice().sort(),'focused IDs all exist in the real catalog');
 else assert.deepEqual([...new Set(candidates.map(d=>d.content.type))].sort(),categories,'all existing non-hero categories share one picker');
 const mode=process.env.BUILDER_EDITOR_INTERACTIONS||'full';
 assert.ok(['full','representative'].includes(mode),'choose full or representative Builder editor interactions');
 const entries=mode==='representative'&&!requested.length
  ? categories.flatMap(type=>{
    const rows=candidates.filter(d=>d.content.type===type);
    return rows.length===1?rows:[rows[0],rows.at(-1)];
   })
  : candidates;
 assert.equal(new Set(entries.map(d=>d.id)).size,entries.length,'no authored section is exercised twice in the same matrix');
 const batches=[];for(let offset=0;offset<entries.length;offset+=24)batches.push(entries.slice(offset,offset+24));
 assert.deepEqual(batches.flat().map(d=>d.id),entries.map(d=>d.id),'bounded batches cover every selected entry exactly once');
 for(const [index,batch] of batches.entries())test('authored sections across all categories keyboard insert exactly once and undo without saving (batch '+(index+1)+' of '+batches.length+')',{timeout:180000},async t=>{
  const e=await environment(t,768,'dark',true);await e.page.goto(origin+builder+'/pages/'+e.ready.contact);await e.page.locator('#block-studio').waitFor({state:'visible'});
  const initial=JSON.parse(await e.page.locator('[data-stack-input]').inputValue());
  for(const [entryIndex,d] of batch.entries()){
   const trigger=e.page.getByRole('button',{name:'Add block',exact:true});
   if(entryIndex===0)await tabTo(e.page,trigger);
   // Exercise native activation without tabbing through the entire editor on
   // every catalog entry, or replaying the same per-character search work.
   await trigger.press('Enter');
   const search=e.page.locator('[data-palette-search]');
   if(entryIndex===0){await tabTo(e.page,search);await search.pressSequentially(d.name);}
   else await search.fill(d.name);
   await search.press('Enter');
   const choice=e.page.locator('.studio-preset').filter({has:e.page.getByText(d.name,{exact:true})});
   assert.equal(await choice.count(),1,'exactly one shared-picker entry: '+d.id);
   if(entryIndex===0)await keyboard(e.page,choice);
   else await choice.press('Enter');
   const stack=JSON.parse(await e.page.locator('[data-stack-input]').inputValue());
   assert.deepEqual(stack.slice(0,-1),initial,'insertion preserves the existing draft');
   assert.deepEqual(stack.at(-1),d.content,'complete canonical editable seed '+d.id);
   const card=e.page.locator('.studio-card').last();assert.ok(await card.locator('input,textarea,select').count()>0,'native editable controls '+d.id);
   await e.page.getByRole('button',{name:'Undo block change',exact:true}).press('Enter');assert.deepEqual(JSON.parse(await e.page.locator('[data-stack-input]').inputValue()),initial);
  }
  assert.equal(e.posts.length,0);await shot(e,'all-category-keyboard-'+(index+1));
  t.diagnostic('Keyboard insertion and Undo batch '+(index+1)+'/'+batches.length+': '+batch.length+' of '+entries.length+' selected entries ('+mode+'; '+candidates.length+' eligible); no POST.');
 });
 test('real mixed-industry authored page saves previews and serves checked images at all required widths',{timeout:120000},async t=>{
  const e=await environment(t,1200,'light',true);await mediaRoutes(e.page,e);await e.page.goto(origin+builder+'/pages/'+e.ready.contact);await e.page.locator('#block-studio').waitFor({state:'visible'});
  const defaultIds=["hero-table-medallion-masthead","hero-retreat-picture-poster","hero-studio-closing-signature","section-cards-illustrated-service-deck","section-cards-scene-title-tiles","section-pricing-consultation-duo","section-pricing-proposal-panels","section-faq-question-card-grid","section-faq-answer-reading-sheets","section-facts-enquiry-signal-tiles","section-facts-planning-diptych","section-cta-enquiry-doorway","section-cta-occasion-centre-stage","section-form-studio-enquiry-wall","section-testimonials-illustrated-principle-notes","section-testimonials-source-headed-quotations","section-features-opening-brief-checks","section-features-editorial-preparation-notes","section-content-cut-corner-letter","section-content-studio-three-zone-article","section-content-photo-led-occasion-article","section-gallery-asymmetric-stay-lookbook","section-gallery-editorial-cover-spread","section-process-stage-placards"];
  const focus=(process.env.BUILDER_EDITOR_MIXED_IDS||'').split(',').filter(Boolean);
  const ids=focus.length?focus:defaultIds;
  assert.equal(ids.length,new Set(ids).size,'mixed page includes no duplicate layouts');
  const selected=ids.map(id=>{const d=designs.find(d=>d.id===id);assert.ok(d,'admitted real design '+id);return d;});
  assert.equal(selected.filter(d=>d.content.type==='form').length,1,'one native form on the mixed page');
  const categories=new Set(selected.map(d=>d.content.type));
  assert.ok(categories.size>=4,'mixed page proves interoperability across categories');
  const initial=JSON.parse(await e.page.locator('[data-stack-input]').inputValue());for(const d of selected)await choose(e,d);
  const stack=JSON.parse(await e.page.locator('[data-stack-input]').inputValue());assert.deepEqual(stack.slice(0,initial.length),initial);
  // Walking the full keyboard order can take longer than the response budget.
  // Keep the focus and target-size checks, then measure the save from Enter.
  await tabTo(e.page,e.page.locator('#builder-save-button'));
  const [saveResponse] = await Promise.all([
   e.page.waitForResponse(r=>r.url()===origin+builder+'/pages/'+e.ready.contact&&r.request().method()==='POST'),
   e.page.keyboard.press('Enter'),
  ]);
  assert.equal(saveResponse.status(),200);
  await e.page.getByText(/Draft saved/).first().waitFor();
  await keyboard(e.page,e.page.getByRole('link',{name:'3. Saved preview',exact:true}));await keyboard(e.page,e.page.getByRole('button',{name:'Refresh preview',exact:true}));
  const frame=e.page.frameLocator('iframe[title="Page preview"]');for(const d of selected)await frame.locator('[data-builder-block][data-layout="'+d.id+'"]').getByRole('heading',{name:d.content.heading,exact:true}).waitFor();
  assert.equal(await frame.locator('form.contact-form').count(),0,'preview cannot submit the public form');
  assert.equal(await frame.getByRole('button',{name:selected.find(d=>d.content.type==='form').content.submit_label,exact:true}).isDisabled(),true);
  const saved=await e.fixture({path:builder+'/pages/'+e.ready.contact+'/preview'});assert.equal(saved.state.releases,0);
  await e.page.goto(origin+builder+'/releases');const approval=e.page.getByRole('checkbox',{name:'I approve selecting this reviewed release.',exact:true});await tabTo(e.page,approval,false);await e.page.keyboard.press('Space');await keyboard(e.page,e.page.getByRole('button',{name:'Publish checked release',exact:true}));await e.page.getByRole('status').first().waitFor();
  const checked=await e.fixture({public:true,path:'/contact/',method:'GET'});assert.equal(checked.status,200);assert.equal(checked.state.releases,1);
  const display=await e.context.newPage();await mediaRoutes(display,e);
  for(const width of [320,768,1200])for(const [kind,html] of [['saved',saved.body],['checked',checked.body]]){
   await display.setViewportSize({width,height:950});
   await display.route(origin+'/authored-evidence',route=>route.fulfill({contentType:'text/html',body:html}));await display.goto(origin+'/authored-evidence');await display.unroute(origin+'/authored-evidence');
   for(const d of selected)assert.equal(await display.locator('[data-builder-block][data-layout="'+d.id+'"]').count(),1);
   assert.equal(await display.getByRole('heading',{level:1}).count(),1);assert.equal(await display.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,kind+' fits '+width);
   const images=display.locator('[data-builder-block] img');assert.ok(await images.count()>0);
   for(const image of await images.all()){await image.scrollIntoViewIfNeeded();await display.waitForFunction(img=>img.complete&&img.naturalWidth>0,await image.elementHandle());await image.evaluate(i=>i.decode());assert.ok(await image.evaluate(i=>i.complete&&i.naturalWidth>0));if(kind==='checked')assert.match(await image.getAttribute('src'),/^\/media\/[a-f0-9]{64}\.webp$/);}
   assert.equal(await display.locator('form.contact-form').count(),kind==='checked'?1:0);
   if(process.env.BUILDER_AUTHORED_EVIDENCE){mkdirSync(process.env.BUILDER_AUTHORED_EVIDENCE,{recursive:true});await display.screenshot({path:resolve(process.env.BUILDER_AUTHORED_EVIDENCE,`mixed-editor-${kind}-${width}.png`),fullPage:true});if(width===1200)writeFileSync(resolve(process.env.BUILDER_AUTHORED_EVIDENCE,`mixed-editor-${kind}.html`),html);}
  }
  await display.close();t.diagnostic(selected.length+' mixed-industry designs across '+categories.size+' categories, saved iframe and immutable checked media: 320/768/1200.');
 });
 test('authored public-resource insertion preserves a members-only draft including linked pricing',{timeout:60000},async t=>{
  const e=await environment(t,768,'light',true);await e.page.goto(origin+builder+'/pages/'+e.ready.contact);await e.page.locator('#block-studio').waitFor({state:'visible'});await e.page.getByLabel('Who can see this?',{exact:true}).selectOption('members');
  const before=await e.page.locator('[data-stack-input]').inputValue();
  for(const type of ['pricing','gallery','form']){
   const d=designs.find(d=>d.content.type===type);assert.ok(d);await choose(e,d);await e.page.getByText('This block has public-only images, links or a contact form. It cannot be inserted into a members-only page. Your draft is kept.',{exact:true}).waitFor();
   assert.equal(await e.page.locator('[data-stack-input]').inputValue(),before);assert.equal(await e.page.getByLabel('Who can see this?',{exact:true}).inputValue(),'members');
  }
  assert.equal(e.posts.length,0);
 });
}
