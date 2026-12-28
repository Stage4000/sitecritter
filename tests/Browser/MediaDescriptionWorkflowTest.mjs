import assert from 'node:assert/strict';import{spawn}from'node:child_process';import{once}from'node:events';import{createInterface}from'node:readline';import{readFileSync,mkdirSync}from'node:fs';import{resolve}from'node:path';import{fileURLToPath,pathToFileURL}from'node:url';import{before,after,test}from'node:test';import{createHash}from'node:crypto';
const{chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');const root=fileURLToPath(new URL('../..',import.meta.url)),base='/services/10/media/descriptions';let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});after(async()=>{await browser?.close();});
async function environment(t,width=390,theme='light',javascriptEnabled=false){
 const child=spawn(process.env.PHP_BINARY||'php',[resolve(root,'tests/Browser/media-description-fixture.php')]);const done=once(child,'exit'),lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();let stderr='',pending=Promise.resolve();child.stderr.on('data',b=>stderr+=b);const ready=JSON.parse((await lines.next()).value);assert.equal(ready.ready,true);assert.equal(ready.database,'sqlite');assert.match(ready.origin,/^http:\/\/127\.0\.0\.1:[0-9]+$/);const control=value=>{const next=pending.then(async()=>{child.stdin.write(JSON.stringify(value)+'\n');const line=await lines.next();assert.equal(line.done,false,stderr);return JSON.parse(line.value).result;});pending=next.catch(()=>{});return next;};
 const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:javascriptEnabled,colorScheme:theme==='light'?'dark':'light'}),unexpected=[],posts=[];await context.route('**/*',route=>{const url=new URL(route.request().url());if(url.origin===ready.origin)return route.continue();if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:readFileSync(process.env.FORMS_BOOTSTRAP_CSS)});unexpected.push(url.href);return route.abort();});context.on('request',request=>{if(request.method()==='POST'&&new URL(request.url()).pathname.startsWith(base))posts.push(request);});
 t.after(async()=>{await context.close();await pending;child.stdin.end();assert.equal((await done)[0],0,stderr);assert.equal(stderr,'');assert.deepEqual(unexpected,[]);});
 const login=async(email='media-owner@example.test')=>{await context.clearCookies();const page=await context.request.get(ready.origin+'/login');assert.equal(page.status(),200);const csrf=(await page.text()).match(/name="_csrf" value="([a-f0-9]+)"/)[1];const result=await context.request.post(ready.origin+'/login',{form:{_csrf:csrf,email,password:'media-fixture-password'},maxRedirects:0});assert.equal(result.status(),302);return csrf;};await login();const page=await context.newPage();page.setDefaultTimeout(7000);return{page,context,origin:ready.origin,control,posts,login,width,theme};
}
async function tabTo(page,target,large=true){await target.scrollIntoViewIfNeeded();for(let n=0;n<180&&!await target.evaluate(e=>e===document.activeElement);n++)await page.keyboard.press('Tab');assert.equal(await target.evaluate(e=>e===document.activeElement),true,'native Tab reaches the task');if(large)assert.ok((await target.boundingBox()).height>=44,'task target is at least44px');}
async function keyboard(page,target){await tabTo(page,target);await page.keyboard.press('Enter');}
async function check(page,target){await tabTo(page,target,false);await page.keyboard.press('Space');assert.equal(await target.isChecked(),true);}
async function appearance(e,name,scale=100){await e.page.evaluate(({theme,scale})=>{document.documentElement.dataset.bsTheme=theme;document.documentElement.style.fontSize=scale+'%';},{theme:e.theme,scale});assert.equal(await e.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);if(process.env.MEDIA_DESCRIPTION_SCREENSHOTS){mkdirSync(process.env.MEDIA_DESCRIPTION_SCREENSHOTS,{recursive:true});await e.page.screenshot({path:resolve(process.env.MEDIA_DESCRIPTION_SCREENSHOTS,`${name}-${e.width}-${e.theme}.png`),fullPage:true});}}
async function choose(e,assets){await e.page.goto(e.origin+base);await e.page.getByRole('heading',{name:'Choose up to 24 existing images',exact:true}).waitFor();for(const a of assets)await check(e.page,e.page.getByRole('checkbox',{name:a.name,exact:true}));await keyboard(e.page,e.page.getByRole('button',{name:'Edit selected descriptions',exact:true}));await e.page.getByRole('heading',{name:'Edit the captured defaults',exact:true}).waitFor();}
async function review(e,assets,values){for(let i=0;i<assets.length;i++)await e.page.getByLabel('Default description for '+assets[i].name,{exact:true}).fill(values[i]);await keyboard(e.page,e.page.getByRole('button',{name:'Review description changes',exact:true}));await e.page.getByRole('heading',{name:'Review description changes',exact:true}).waitFor();}
async function apply(e){await check(e.page,e.page.getByRole('checkbox',{name:'I approve applying all these reviewed default descriptions.',exact:true}));const result=e.page.waitForResponse(r=>new URL(r.url()).pathname===base+'/apply'&&r.request().method()==='POST');await keyboard(e.page,e.page.getByRole('button',{name:'Apply reviewed descriptions',exact:true}));return result;}
async function seed(e,name,description){return{...await e.control({op:'seed',name,description}),name};}
function preserved(before,after){for(const key of ['events','jobs','revisions','articles','article_revisions','products','product_audits','files'])assert.deepEqual(after[key],before[key],key+' stays unchanged');assert.deepEqual(after.assets.map(a=>[a.id,a.website_id,a.original_name,a.public_path]),before.assets.map(a=>[a.id,a.website_id,a.original_name,a.public_path]));}
for(const[width,theme]of[[390,'light'],[1440,'dark']])test(`native description batch review receipt and real authenticated photo ${width} ${theme}`,async t=>{
 const e=await environment(t,width,theme),a=await seed(e,'Workshop.webp','Before workshop.'),b=await seed(e,'Garden.webp','Before garden.');const before=await e.control({op:'state'});await e.page.goto(e.origin+'/services/10/media');const entry=e.page.getByRole('link',{name:'Review descriptions for existing images (new tab)',exact:true});assert.equal(await entry.getAttribute('target'),'_blank');const original=e.page;const[workbench]=await Promise.all([e.context.waitForEvent('page'),keyboard(e.page,entry)]);e.page=workbench;await e.page.getByRole('heading',{name:'Choose up to 24 existing images',exact:true}).waitFor();assert.equal(await e.page.evaluate(()=>window.opener),null);assert.equal(original.isClosed(),false);for(const asset of[a,b])await check(e.page,e.page.getByRole('checkbox',{name:asset.name,exact:true}));await keyboard(e.page,e.page.getByRole('button',{name:'Edit selected descriptions',exact:true}));await e.page.getByRole('heading',{name:'Edit the captured defaults',exact:true}).waitFor();const image=e.page.locator('.description-card img').first();await image.waitFor();assert.equal(await image.evaluate(i=>i.complete&&i.naturalWidth>=100),true);const photo=await e.context.request.get(e.origin+'/services/10/media/'+a.id+'/image');assert.equal(photo.status(),200);assert.equal(photo.headers()['content-type'],'image/webp');assert.equal(createHash('sha256').update(await photo.body()).digest('hex'),createHash('sha256').update(readFileSync(resolve(root,'public/assets/builder-demos/studio-hero-thumb.webp'))).digest('hex'));
 await review(e,[a,b],['0','']);assert.deepEqual(await e.control({op:'state'}),before,'choosing/editing/reviewing does not write');assert.match(await e.page.locator('main').innerText(),/Before workshop/);assert.match(await e.page.locator('main').innerText(),/Blank \(decorative default\)/);const count=e.posts.length;await keyboard(e.page,e.page.getByRole('button',{name:'Apply reviewed descriptions',exact:true}));assert.equal(e.posts.length,count,'native confirmation prevents apply POST');assert.equal(await e.page.getByRole('checkbox').evaluate(el=>el.validity.valueMissing),true);await appearance(e,'review',theme==='dark'?200:100);const result=await apply(e);assert.equal(result.status(),303);await e.page.getByRole('heading',{name:'Image description request recorded',exact:true}).waitFor();const after=await e.control({op:'state'});assert.equal(after.assets.find(r=>r.id===a.id).alt_text,'0');assert.equal(after.assets.find(r=>r.id===b.id).alt_text,null);assert.equal(after.operations,1);assert.equal(after.descriptionAudits,1);preserved(before,after);await appearance(e,'receipt',theme==='dark'?200:100);const photoAfter=await e.context.request.get(e.origin+'/services/10/media/'+a.id+'/image');assert.deepEqual(await photoAfter.body(),await photo.body());
});
test('blank and written default filters keep selected images and do not edit them',async t=>{
 const e=await environment(t,320,'dark'),{page,origin,control}=e;
 const blank=await seed(e,'Blank.webp',''),written=await seed(e,'Written.webp','0');
 const original=await control({op:'state'});
 await page.goto(origin+base);
 await check(page,page.getByRole('checkbox',{name:written.name,exact:true}));
 const filter=page.getByLabel('Default description',{exact:true});
 await tabTo(page,filter);assert.equal(await filter.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');
 await filter.selectOption('blank');
 await keyboard(page,page.getByRole('button',{name:'Find images',exact:true}));
 await page.getByRole('status').filter({hasText:'1 selected on this website.'}).waitFor();
 assert.equal(await filter.inputValue(),'blank');
 assert.equal(await page.getByRole('checkbox',{name:written.name,exact:true}).count(),0);
 await check(page,page.getByRole('checkbox',{name:blank.name,exact:true}));
 await filter.selectOption('written');
 await keyboard(page,page.getByRole('button',{name:'Find images',exact:true}));
 await page.getByRole('status').filter({hasText:'2 selected on this website.'}).waitFor();
 assert.equal(await filter.inputValue(),'written');
 assert.equal(await page.getByRole('checkbox',{name:blank.name,exact:true}).count(),0);
 assert.equal(await page.getByRole('checkbox',{name:written.name,exact:true}).isChecked(),true);
 await appearance(e,'default-filters');
 await keyboard(page,page.getByRole('button',{name:'Edit selected descriptions',exact:true}));
 await page.getByRole('heading',{name:'Edit the captured defaults',exact:true}).waitFor();
 assert.equal(await page.getByLabel('Default description for '+written.name,{exact:true}).inputValue(),'0');
 assert.equal(await page.getByLabel('Default description for '+blank.name,{exact:true}).inputValue(),'');
 assert.deepEqual(await control({op:'state'}),original);
 const invalid=await e.context.request.get(origin+base+'?default_description%5B%5D=blank');assert.equal(invalid.status(),422);
});

test('native multibyte validation retains full input and Edit preserves both captured rows',async t=>{
 const e=await environment(t),a=await seed(e,'One.webp','Old one.'),b=await seed(e,'Two.webp','Old two.');await choose(e,[a,b]);const bad='界'.repeat(86);await e.page.getByLabel('Default description for '+a.name,{exact:true}).fill(bad);await e.page.getByLabel('Default description for '+b.name,{exact:true}).fill('Keep this pending value.');await keyboard(e.page,e.page.getByRole('button',{name:'Review description changes',exact:true}));await e.page.getByRole('alert').waitFor();assert.equal(await e.page.getByLabel('Default description for '+a.name,{exact:true}).inputValue(),bad);assert.equal(await e.page.getByLabel('Default description for '+b.name,{exact:true}).inputValue(),'Keep this pending value.');assert.equal((await e.control({op:'state'})).operations,0);await review(e,[a,b],['界'.repeat(85),'Keep this pending value.']);const digest=await e.page.locator(`input[name="rows[${a.id}][digest]"]`).first().inputValue();await keyboard(e.page,e.page.getByRole('button',{name:'Edit these descriptions',exact:true}));await e.page.getByRole('heading',{name:'Edit the captured defaults',exact:true}).waitFor();assert.equal(await e.page.getByLabel('Default description for '+a.name,{exact:true}).inputValue(),'界'.repeat(85));assert.equal(await e.page.locator(`input[name="rows[${a.id}][digest]"]`).inputValue(),digest);await review(e,[a,b],['界'.repeat(85),'Keep this pending value.']);await apply(e);await e.page.getByRole('heading',{name:'Image description request recorded',exact:true}).waitFor();assert.equal((await e.control({op:'state'})).assets.find(r=>r.id===a.id).alt_text,'界'.repeat(85));
});
test('native stale batch keeps every original row and refuses all updates',async t=>{
 const e=await environment(t),a=await seed(e,'One.webp','Original one.'),b=await seed(e,'Two.webp','Original two.');await choose(e,[a,b]);await review(e,[a,b],['Proposed one.','Proposed two.']);const fields=await e.page.locator('form[action$="/apply"]').evaluate(form=>Object.fromEntries(new FormData(form)));await e.control({op:'drift',id:b.id,description:'Changed outside original search.'});const before=await e.control({op:'state'});const result=await apply(e);assert.equal(result.status(),409);await e.page.getByRole('heading',{name:'Check your original description request',exact:true}).waitFor();assert.match(await e.page.locator('main').innerText(),/Original one/);assert.match(await e.page.locator('main').innerText(),/Original two/);assert.match(await e.page.locator('main').innerText(),/Proposed one/);assert.match(await e.page.locator('main').innerText(),/Proposed two/);for(const asset of[a,b])for(const field of['digest','before','value'])assert.equal(await e.page.locator(`input[name="rows[${asset.id}][${field}]"]`).inputValue(),fields[`rows[${asset.id}][${field}]`]);assert.deepEqual(await e.control({op:'state'}),before);assert.equal(e.posts.filter(r=>new URL(r.url()).pathname===base+'/apply').length,1);await appearance(e,'stale');
});
test('native lost acknowledgement recovers original receipt and exact replay never reapplies a later edit',async t=>{
 const e=await environment(t),a=await seed(e,'One.webp','Original.');await choose(e,[a]);await review(e,[a],['Recorded default.']);await e.control({op:'commit-fault'});const result=await apply(e);assert.equal(result.status(),503);await e.page.getByRole('heading',{name:'Check your original description request',exact:true}).waitFor();assert.equal((await e.control({op:'state'})).operations,1);const receipt=e.page.getByRole('link',{name:'Check this request’s receipt',exact:true});const[popup]=await Promise.all([e.context.waitForEvent('page'),keyboard(e.page,receipt)]);await popup.getByRole('heading',{name:'Image description request recorded',exact:true}).waitFor();assert.equal(await popup.evaluate(()=>window.opener),null);await e.control({op:'drift',id:a.id,description:'Later current default.'});const before=await e.control({op:'state'});await check(e.page,e.page.getByRole('checkbox',{name:'I checked the receipt and want to retry this exact original request.',exact:true}));const response=e.page.waitForResponse(r=>new URL(r.url()).pathname===base+'/apply'&&r.request().method()==='POST');await keyboard(e.page,e.page.getByRole('button',{name:'Retry original description request',exact:true}));assert.equal((await response).status(),303);await e.page.getByRole('heading',{name:'Image description request recorded',exact:true}).waitFor();assert.match(await e.page.locator('main').innerText(),/Recorded default/);assert.match(await e.page.locator('main').innerText(),/Later current default/);assert.match(await e.page.locator('main').innerText(),/different from this receipt/);assert.deepEqual(await e.control({op:'state'}),before);await appearance(e,'recovered');
});
test('native search and paging retain selection across pages before capturing editable defaults',async t=>{
 const e=await environment(t);const assets=[];for(let i=1;i<=26;i++)assets.push(await seed(e,'Image '+i+'.webp','Group default.'));await e.page.goto(e.origin+base);await check(e.page,e.page.getByRole('checkbox',{name:assets[25].name,exact:true}));await keyboard(e.page,e.page.getByRole('button',{name:'Older images',exact:true}));await e.page.getByRole('checkbox',{name:assets[0].name,exact:true}).waitFor();await check(e.page,e.page.getByRole('checkbox',{name:assets[0].name,exact:true}));await keyboard(e.page,e.page.getByRole('button',{name:'Edit selected descriptions',exact:true}));await e.page.getByRole('heading',{name:'Edit the captured defaults',exact:true}).waitFor();assert.equal(await e.page.locator('input[name$="[value]"]').count(),2);assert.equal(await e.page.getByLabel('Default description for '+assets[0].name,{exact:true}).inputValue(),'Group default.');assert.equal(await e.page.getByLabel('Default description for '+assets[25].name,{exact:true}).inputValue(),'Group default.');assert.equal((await e.control({op:'state'})).operations,0);
});
test('remove a carried image without losing the current page and other choices',async t=>{
 const e=await environment(t,320,'dark'),{page,origin,control,context}=e;
 const assets=[];for(let i=1;i<=26;i++)assets.push(await seed(e,'Set '+String(i).padStart(2,'0')+'.webp','Written group description.'));
 const before=await control({op:'state'});
 await page.goto(origin+base);
 await page.getByLabel('Search image names and descriptions').fill('Set');
 await page.getByLabel('Default description',{exact:true}).selectOption('written');
 await keyboard(page,page.getByRole('button',{name:'Find images',exact:true}));
 // The same checkboxes exist before and after the native search POST.
 // Wait for the submitted query in the new document, beyond the typed value.
 await page.locator('input[name="q"][value="Set"]').waitFor();
 assert.equal(await page.getByLabel('Default description',{exact:true}).inputValue(),'written');
 await check(page,page.getByRole('checkbox',{name:assets[25].name,exact:true}));
 await check(page,page.getByRole('checkbox',{name:assets[24].name,exact:true}));
 await keyboard(page,page.getByRole('button',{name:'Older images',exact:true}));
 const carried=page.getByRole('region',{name:'Selected outside these results',exact:true});
 const remove=carried.getByRole('button',{name:'Remove '+assets[25].name+' from the batch',exact:true});
 await remove.waitFor();
 await check(page,page.getByRole('checkbox',{name:assets[0].name,exact:true}));
 const posted=await page.locator('form').filter({has:remove}).evaluate(form=>new URLSearchParams(new FormData(form)).toString());
 const wrong=new URLSearchParams(posted);wrong.set('remove_selection',String(assets[23].id));
 const invalid=await context.request.post(origin+base,{data:wrong.toString(),headers:{'Content-Type':'application/x-www-form-urlencoded'}});
 assert.equal(invalid.status(),422);assert.match(await invalid.text(),/Choose a carried image/);
 assert.deepEqual(await control({op:'state'}),before);
 await appearance(e,'carried-selection',200);
 await Promise.all([page.waitForNavigation(),keyboard(page,remove)]);
 await page.getByRole('status').filter({hasText:'2 selected on this website.'}).waitFor();
 assert.equal(await page.getByRole('checkbox',{name:assets[0].name,exact:true}).isChecked(),true);
 assert.equal(await page.getByRole('checkbox',{name:assets[25].name,exact:true}).count(),0);
 assert.equal(await carried.getByRole('button').count(),1);
 assert.match(await carried.innerText(),new RegExp(assets[24].name));
 assert.equal(await page.getByLabel('Search image names and descriptions').inputValue(),'Set');
 assert.equal(await page.getByLabel('Default description',{exact:true}).inputValue(),'written');
 await keyboard(page,page.getByRole('button',{name:'Edit selected descriptions',exact:true}));
 await page.getByRole('heading',{name:'Edit the captured defaults',exact:true}).waitFor();
 assert.equal(await page.locator('input[name$="[value]"]').count(),2);
 assert.equal(await page.getByLabel('Default description for '+assets[25].name,{exact:true}).count(),0);
 for(const index of [0,24])assert.equal(await page.getByLabel('Default description for '+assets[index].name,{exact:true}).inputValue(),'Written group description.');
 assert.deepEqual(await control({op:'state'}),before);
});
test('real-session foreign and admin denial and body-only CSRF keep metadata private',async t=>{
 const e=await environment(t),a=await seed(e,'PRIVATE_OWNER_IMAGE.webp','PRIVATE_OWNER_DESCRIPTION');await choose(e,[a]);const form=await e.page.locator('[data-description-edit]').evaluate(el=>Object.fromEntries(new FormData(el)));const csrf=form._csrf;delete form._csrf;const noBodyToken=await e.context.request.post(e.origin+base+'/review?_csrf='+csrf,{form,maxRedirects:0});assert.equal(noBodyToken.status(),403);assert.match(noBodyToken.headers()['cache-control'],/private.*no-store/);await e.login('other-media-owner@example.test');const foreign=await e.context.request.get(e.origin+base,{maxRedirects:0});assert.equal(foreign.status(),404);assert.equal((await foreign.text()).includes('PRIVATE_OWNER_DESCRIPTION'),false);await e.login('media-admin@example.test');const admin=await e.context.request.get(e.origin+base,{maxRedirects:0});assert.equal(admin.status(),403);await e.login();await e.control({op:'revoke-role'});const revoked=await e.context.request.get(e.origin+base,{maxRedirects:0});assert.equal(revoked.status(),403);assert.equal((await revoked.text()).includes('PRIVATE_OWNER_IMAGE'),false);assert.equal((await e.control({op:'state'})).operations,0);
});

test('Description byte feedback respects multilingual limits and an unchanged legacy default',async t=>{
 const e=await environment(t,320,'dark',true),a=await seed(e,'Multilingual.webp','Old text'),b=await seed(e,'Legacy.webp','Original legacy text');
 const legacy='界'.repeat(90);
 await e.control({op:'drift',id:b.id,description:legacy});
 const before=await e.control({op:'state'});
 await choose(e,[a,b]);
 const aField=e.page.getByLabel('Default description for '+a.name,{exact:true}),bField=e.page.getByLabel('Default description for '+b.name,{exact:true});
 const aMeter=e.page.locator('#description-limit-'+a.id),bMeter=e.page.locator('#description-limit-'+b.id);
 assert.match(await bMeter.innerText(),/270 bytes.*unchanged/);
 assert.equal(await bField.getAttribute('aria-invalid'),null);
 const posts=e.posts.length;
 await aField.fill('界'.repeat(85));
 assert.match(await aMeter.innerText(),/255 of 255/);
 assert.equal(await aField.getAttribute('aria-invalid'),null);
 await aField.fill('界'.repeat(85)+'a');
 assert.match(await aMeter.innerText(),/256 bytes.*1 byte before review/);
 await aField.fill('界'.repeat(86));
 assert.match(await aMeter.innerText(),/258 bytes.*3 bytes/);
 assert.equal(await aField.getAttribute('aria-invalid'),'true');
 await bField.fill(legacy+'🙂');
 assert.match(await bMeter.innerText(),/274 bytes.*19 bytes/);
 await bField.fill(legacy);
 assert.match(await bMeter.innerText(),/270 bytes.*unchanged/);
 assert.equal(await bField.getAttribute('aria-invalid'),null);
 await aField.fill('🙂');
 assert.match(await aMeter.innerText(),/4 of 255/);
 assert.equal(await aField.getAttribute('aria-invalid'),null);
 assert.equal(e.posts.length,posts);
 assert.deepEqual(await e.control({op:'state'}),before);
 await appearance(e,'description-byte-feedback',200);
 await keyboard(e.page,e.page.getByRole('button',{name:'Review description changes',exact:true}));
 await e.page.getByRole('heading',{name:'Review description changes',exact:true}).waitFor();
 assert.deepEqual(await e.control({op:'state'}),before);
 await apply(e);await e.page.getByRole('heading',{name:'Image description request recorded',exact:true}).waitFor();
 const after=await e.control({op:'state'});
 assert.equal(after.assets.find(row=>row.id===a.id).alt_text,'🙂');
 assert.equal(after.assets.find(row=>row.id===b.id).alt_text,legacy);
 preserved(before,after);
});

test('Native description form reports the loaded byte length and permits unchanged long defaults',async t=>{
 const e=await environment(t,320,'light'),a=await seed(e,'Long.webp','Old');
 const legacy='界'.repeat(90);await e.control({op:'drift',id:a.id,description:legacy});
 await choose(e,[a]);
 const meter=e.page.locator('#description-limit-'+a.id),field=e.page.getByLabel('Default description for '+a.name,{exact:true});
 assert.match(await meter.innerText(),/At page load: 270 bytes.*unchanged/);
 assert.equal(await field.getAttribute('aria-invalid'),null);
 await appearance(e,'description-native-byte-feedback',200);
});
