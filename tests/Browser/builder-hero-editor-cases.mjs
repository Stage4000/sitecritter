import assert from 'node:assert/strict';
import {readFileSync,readdirSync,mkdirSync,writeFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath} from 'node:url';
import {test} from 'node:test';
const root=fileURLToPath(new URL('../..',import.meta.url));
const heroes=readdirSync(resolve(root,'config/builder-hero-contributions')).filter(f=>f.endsWith('.json')).sort().flatMap(f=>JSON.parse(readFileSync(resolve(root,'config/builder-hero-contributions',f),'utf8')).designs);
const book=JSON.parse(readFileSync(resolve(root,'config/builder-compositions.json'),'utf8'));

/** Registered by Critter's core-editor handoff; no synthetic picker data is injected. */
export function registerBuilderHeroEditorTests({environment,origin,builder,keyboard,tabTo,shot}){
 async function choose(e,title,query=title){
  await keyboard(e.page,e.page.getByRole('button',{name:'Add block',exact:true}));
  const search=e.page.locator('[data-palette-search]');await tabTo(e.page,search);await search.fill('');await search.pressSequentially(query);await search.press('Enter');
  const button=e.page.locator('.studio-preset').filter({has:e.page.getByText(title,{exact:true})});
  assert.equal(await button.count(),1,'one shared-picker choice for '+title);
  const design=heroes.find(d=>d.name===title);if(design)assert.deepEqual(await button.locator('.studio-composition-row').evaluateAll(rows=>rows.map(row=>row.children.length)),design.preview_rows.map(row=>row.length),'preview communicates this hero hierarchy');
  await keyboard(e.page,button);
  return e.page.locator('.studio-card').last();
 }
 test('authored heroes are keyboard searchable editable and reversible in the same shared picker',async t=>{
  const e=await environment(t,768,'dark',true);await e.page.goto(origin+builder+'/pages/'+e.ready.contact);await e.page.locator('#block-studio').waitFor({state:'visible'});
  const initial=JSON.parse(await e.page.locator('[data-stack-input]').inputValue());
  const requested=[...new Set((process.env.BUILDER_EDITOR_HERO_IDS||'').split(',').filter(Boolean))];
  const missing=requested.filter(id=>!heroes.some(design=>design.id===id));
  assert.deepEqual(missing,[],'focused hero picker IDs must exist in the real catalog');
  const selected=requested.length?heroes.filter(design=>requested.includes(design.id)):heroes;
  assert.ok(selected.length>0,'at least one real hero is checked');
  for(const design of selected){
   const card=await choose(e,design.name);
   const stack=JSON.parse(await e.page.locator('[data-stack-input]').inputValue());
   assert.deepEqual(stack.slice(0,-1),initial,'insertion preserves unrelated industry content');
   assert.deepEqual(stack.at(-1),design.content,'every authored typed field reaches the editable block');
   assert.equal(await card.getByLabel('Heading',{exact:true}).inputValue(),design.content.heading);
   assert.equal(await card.getByLabel('Subheading',{exact:true}).inputValue(),design.content.subheading);
   assert.equal(await card.getByLabel('Body text',{exact:true}).inputValue(),design.content.body);
   await keyboard(e.page,card.locator('.studio-settings > summary'));
   assert.equal(await card.getByLabel('Layout').inputValue(),design.id,'registered layout survives the normal settings control');
   assert.equal(await card.getByLabel('Button text',{exact:true}).inputValue(),design.content.button.label);
   await keyboard(e.page,e.page.getByRole('button',{name:'Undo block change',exact:true}));
   assert.deepEqual(JSON.parse(await e.page.locator('[data-stack-input]').inputValue()),initial);
  }
  assert.equal(e.posts.length,0,'search insert settings and Undo never save or publish');
  await shot(e,'hero-picker-keyboard');t.diagnostic('Native keyboard insertion and Undo verified '+selected.length+' authored heroes.');
 });
 test('owned-image heroes mix with other industries through the saved editor iframe and checked release',async t=>{
  const e=await environment(t,1200,'light',true);await e.page.goto(origin+builder+'/pages/'+e.ready.contact);await e.page.locator('#block-studio').waitFor({state:'visible'});
  const starting=JSON.parse(await e.page.locator('[data-stack-input]').inputValue());
  const hero=heroes.find(d=>d.id==='hero-picture-action-stage'),header=heroes.find(d=>d.id==='hero-frontispiece-brief');
  const card=await choose(e,hero.name);
  await keyboard(e.page,card.getByText('Edit image',{exact:true}));
  await card.getByLabel('Choose from your media library').selectOption(e.ready.photo);
  await card.getByLabel('Image description (alt text)',{exact:true}).fill('Owned image chosen for the introduction');
  for(const id of ['composition-3-6-3','composition-12_6-6_3-3-3-3']){
   const d=book.designs.find(x=>x.id===id),kit=book.kits[d.kit];await choose(e,kit[1]+' · '+d.rhythm,kit[1]);
  }
  await choose(e,header.name);
  const stack=JSON.parse(await e.page.locator('[data-stack-input]').inputValue());assert.deepEqual(stack.slice(0,starting.length),starting);
  const saving=e.page.waitForResponse(r=>r.url()===origin+builder+'/pages/'+e.ready.contact&&r.request().method()==='POST');await keyboard(e.page,e.page.locator('#builder-save-button'));assert.equal((await saving).status(),200);await e.page.getByText(/Draft saved/).first().waitFor();
  await keyboard(e.page,e.page.getByRole('link',{name:'3. Saved preview',exact:true}));await keyboard(e.page,e.page.getByRole('button',{name:'Refresh preview',exact:true}));
  const frame=e.page.frameLocator('iframe[title="Page preview"]');await frame.getByRole('heading',{level:1,name:hero.content.heading,exact:true}).waitFor();await frame.getByRole('heading',{level:2,name:header.content.heading,exact:true}).waitFor();
  await frame.getByAltText('Owned image chosen for the introduction',{exact:true}).waitFor();assert.equal(await frame.getByAltText('Owned image chosen for the introduction',{exact:true}).evaluate(img=>img.complete&&img.naturalWidth===160),true);
  assert.equal(await frame.getByAltText(header.content.image_alt,{exact:true}).evaluate(img=>img.complete&&img.naturalWidth>0),true,'approved default artwork loads in the saved iframe');
  const saved=await e.fixture({path:builder+'/pages/'+e.ready.contact+'/preview'});assert.equal(saved.state.releases,0,'preview does not publish');
  await e.page.goto(origin+builder+'/releases');const approval=e.page.getByRole('checkbox',{name:'I approve selecting this reviewed release.',exact:true});await tabTo(e.page,approval,false);await e.page.keyboard.press('Space');await keyboard(e.page,e.page.getByRole('button',{name:'Publish checked release',exact:true}));await e.page.getByRole('status').first().waitFor();
  const checked=await e.fixture({public:true,path:'/contact/',method:'GET'});assert.equal(checked.status,200);assert.equal(checked.state.releases,1);
  const page=await e.context.newPage();
  await page.route('**/*',async route=>{const u=new URL(route.request().url());if(u.origin===origin&&/^\/media\/[a-f0-9]{64}\.(png|webp)$/.test(u.pathname)){const response=await e.fixture({public:true,path:u.pathname,method:'GET'});assert.equal(response.status,200);return route.fulfill({status:response.status,headers:response.headers,body:Buffer.from(response.bodyBase64,'base64')});}return route.fallback();});
  for(const width of [320,768,1200])for(const [kind,html] of [['saved',saved.body],['checked',checked.body]]){
   await page.setViewportSize({width,height:900});await page.route(origin+'/hero-evidence',route=>route.fulfill({contentType:'text/html',body:html}));await page.goto(origin+'/hero-evidence');await page.unroute(origin+'/hero-evidence');
   for(const id of [hero.id,header.id,'composition-3-6-3','composition-12_6-6_3-3-3-3'])assert.equal(await page.locator('[data-builder-block][data-layout="'+id+'"]').count(),1);
   assert.equal(await page.getByRole('heading',{level:1}).count(),1,'mixed page has one meaningful primary heading');
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,kind+' mixed heroes fit '+width);
   for(const alt of ['Owned image chosen for the introduction',header.content.image_alt]){const image=page.getByAltText(alt,{exact:true});await image.scrollIntoViewIfNeeded();await page.waitForFunction(img=>img.complete&&img.naturalWidth>0,await image.elementHandle());await image.evaluate(img=>img.decode());if(kind==='checked')assert.match(await image.getAttribute('src'),/^\/media\/[a-f0-9]{64}\.(png|webp)$/);}
   if(process.env.BUILDER_HERO_EVIDENCE){mkdirSync(process.env.BUILDER_HERO_EVIDENCE,{recursive:true});await page.screenshot({path:resolve(process.env.BUILDER_HERO_EVIDENCE,`mixed-editor-${kind}-${width}.png`),fullPage:true});if(width===1200)writeFileSync(resolve(process.env.BUILDER_HERO_EVIDENCE,`mixed-editor-${kind}.html`),html);}
  }
  await page.close();t.diagnostic('Two hero designs, retail cards, professional-services FAQ and ordinary content verified through real saved iframe and isolated checked delivery at320/768/1200.');
 });
}
