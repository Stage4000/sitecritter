import assert from 'node:assert/strict';
import {spawn, execFileSync} from 'node:child_process';
import {once} from 'node:events';
import {readFileSync,mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {createInterface} from 'node:readline';
import {before,after,test} from 'node:test';
import {fileURLToPath,pathToFileURL} from 'node:url';
import {registerSavedPageCases} from './builder-saved-page-cases.mjs';
import {registerReleasePageChoiceCases} from './builder-release-page-choice-cases.mjs';
import {registerReleaseRepairCases} from './builder-release-repair-cases.mjs';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS,'utf8');
const styles=readFileSync(new URL('../../public/assets/app.css',import.meta.url),'utf8');
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium',headless:true});});
after(async()=>{await browser?.close();});
registerSavedPageCases({test, browser:()=>browser, bridge, bootstrap});
registerReleaseRepairCases({test, browser:()=>browser, bridge, bootstrap});
registerReleasePageChoiceCases({test, browser:()=>browser, bridge, bootstrap});
function bridge(t){
 const php=spawn(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./builder-publication-fixture.php',import.meta.url))],{stdio:['pipe','pipe','pipe']});
 const lines=createInterface({input:php.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();let stderr='';php.stderr.setEncoding('utf8').on('data',x=>stderr+=x);const done=once(php,'exit');let pending=Promise.resolve();
 t.after(async()=>{php.stdin.end();const[code]=await done;assert.equal(code,0,stderr);});
 return input=>{const response=pending.then(async()=>{php.stdin.write(JSON.stringify(input)+'\n');const line=await lines.next();assert.equal(line.done,false,stderr);return JSON.parse(line.value);});pending=response.catch(()=>{});return response;};
}
test('release actions reject ambiguous or malformed selections without saving', async t=>{
 const call=bridge(t), path='/services/10/builder/releases';
 const before=await call({method:'GET',path});
 for(const [input,notice] of [
   [{action:['publish'],confirm:'1',candidate:'test'},/Choose an explicit action/],
   [{action:'save',stage_move:'test',redirects:'/old -> /'},/Choose one release action at a time/],
   [{action:'save',redirects:'/old -> /',omitted:[['1']]},/Choose pages from this website/],
   [{action:'publish',confirm:'1',candidate:['test']},/Choose an explicit action/],
   [{action:'rollback',confirm:'1',release:['test']},/Choose an explicit action/],
 ]){
  const out=await call({method:'POST',path,form:{_csrf:'publication-fixture-token',revision:before.revision,...input}});
  assert.equal(out.status,409);assert.match(out.body,notice);
  assert.equal(out.revision,before.revision);
  assert.equal(out.audits,before.audits);
  assert.deepEqual(out.selected,before.selected);
 }
});
for(const width of [390,1440]) test(`owner rename remove revert publish rollback keyboard workflow ${width}px`,async t=>{
 const call=bridge(t),ctx=await browser.newContext({viewport:{width,height:950},reducedMotion:'reduce',colorScheme:width===1440?'dark':'light'});t.after(()=>ctx.close());const results=[],unexpected=[];
 const host='site.customer-1.invalid', publicOrigin='https://'+host;
 const publicGet=async target=>{
  const response=await call({admittedRequest:{host,method:'GET',target}});
  return {...response,body:Buffer.from(response.body,'base64').toString('utf8')};
 };
 async function liveRenameState(active, inactive, redirect) {
  const page=await publicGet(active+'/');
  assert.equal(page.status,200);
  assert.ok(page.body.includes('<link rel="canonical" href="'+publicOrigin+active+'/">'));
  const sitemap=await publicGet('/sitemap.xml');
  assert.equal(sitemap.status,200);
  assert.match(sitemap.headers['Content-Type'],/^application\/xml/);
  assert.ok(sitemap.body.includes('<loc>'+publicOrigin+active+'/</loc>'));
  assert.ok(!sitemap.body.includes('<loc>'+publicOrigin+inactive+'/</loc>'));
  for(const spelling of [inactive,inactive+'/']){
   const old=await publicGet(spelling);
   assert.equal(old.status,redirect?308:404);
   assert.equal(old.headers.Location,redirect?publicOrigin+active+'/':undefined);
   assert.equal(old.body,'');
  }
 }

 // Exercise the same native POST sequence without scripts on the phone.
 const scenario=width===390?await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false}):ctx;
 if(scenario!==ctx)t.after(()=>scenario.close());
 await scenario.route('**/*',async route=>{
  const req=route.request(),url=new URL(req.url());
  if(url.origin==='https://platform.example.test'&&req.method()==='GET'&&url.pathname==='/assets/builder-canvas-local-photos.js')return route.fulfill({contentType:'text/javascript',body:readFileSync(new URL('../../public/assets/builder-canvas-local-photos.js',import.meta.url))});
  if (url.origin === 'https://platform.example.test' && req.method() === 'GET' && url.pathname === '/assets/builder-visitor-paths.css') {
      return route.fulfill({contentType: 'text/css', body: readFileSync(new URL('../../public/assets/builder-visitor-paths.css', import.meta.url))});
  }
  if(url.origin==='https://platform.example.test'&&url.pathname==='/assets/media-picker.js')return route.fulfill({contentType:'text/javascript',body:readFileSync(new URL('../../public/assets/media-picker.js',import.meta.url),'utf8')});
  if(url.origin==='https://platform.example.test'&&['/assets/builder-release-pages.css','/assets/builder-release-pages.js','/assets/builder-release-choices.js','/assets/builder-website-preview.css','/assets/builder-website-preview.js','/assets/builder-website-document.js','/assets/builder-site-icon.js','/assets/builder-website-devices.js','/assets/builder-website-blocks.js','/assets/builder-website-links.js','/assets/builder-canvas-preview-controls.js','/assets/builder-canvas-preview.js'].includes(url.pathname)){
   return route.fulfill({contentType:url.pathname.endsWith('.css')?'text/css':'text/javascript',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
  }
  if(url.origin==='https://platform.example.test'&&(url.pathname.startsWith('/assets/scenes/')||url.pathname==='/assets/sitecritter-guide-mascot.webp'))return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
  if(url.hostname==='cdn.jsdelivr.net')return route.fulfill({contentType:'text/css',body:bootstrap});
  if (url.origin === 'https://platform.example.test' && req.method() === 'GET' && ['/assets/builder-listing-editor.css', '/assets/builder-listing-editor.js', '/assets/builder-gallery-comparison.css'].includes(url.pathname)) {
   return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
    body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
  }
  if(url.origin==='https://platform.example.test'&&url.pathname==='/assets/app.css')return route.fulfill({contentType:'text/css',body:styles});
  if(url.origin==='https://platform.example.test'&&url.pathname === '/assets/panel-product.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url)) });
  if (url.origin === 'https://platform.example.test' && ['/assets/builder-page-copy.css', '/assets/builder-page-copy.js', '/assets/builder-page-address.js'].includes(url.pathname)) {
   return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
    body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
  }
  // Exercise the native publication workflow while optional block editor assets are unavailable.
  if(url.origin==='https://platform.example.test'&&['/assets/block-studio.js','/assets/block-studio.css','/assets/builder-draft-save.js','/assets/builder-starter-reset.js'].includes(url.pathname))return route.abort();
  if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
  if(url.origin==='https://platform.example.test'&&url.pathname==='/services/10/builder/releases/preview'&&req.method()==='GET'){
   const snapshot=await call({method:'GET',path:url.pathname,query:Object.fromEntries(url.searchParams)});
   return route.fulfill({status:snapshot.status,contentType:'application/json',body:snapshot.body});
  }
  if(url.origin!=='https://platform.example.test'||!/^\/services\/10\/builder\/(?:releases|pages\/\d+(?:\/preview)?)$/.test(url.pathname)){unexpected.push(url.href);return route.abort();}
  const params=new URLSearchParams(req.postData()||'');const form=Object.fromEntries(params);if(params.has('omitted[]'))form.omitted=params.getAll('omitted[]');
  const result=await call({method:req.method(),path:url.pathname,query:Object.fromEntries(url.searchParams),form});results.push(result);
  if(result.location)return route.fulfill({status:200,contentType:'text/html',headers:{refresh:`0;url=${new URL(result.location,url).href}`},body:''});
  return route.fulfill({status:result.status,contentType:'text/html',body:result.body,headers:{'cache-control':'no-store'}});
 });
 const page=await scenario.newPage();page.setDefaultTimeout(8000);const base='https://platform.example.test/services/10/builder';
 const openRedirects=async()=>{if(await page.locator('#redirect-draft-options').getAttribute('open')===null)await page.getByText('Redirect draft and page exclusions',{exact:true}).click();};
 const submit=async(button,keyboard=false)=>{const response=page.waitForResponse(r=>r.url()===base+'/releases'&&r.request().method()==='POST');if(keyboard){await button.focus();await page.keyboard.press('Enter');}else{await button.click();}await response;await page.locator(`[data-redirect-revision="${results.at(-1).revision}"]`).waitFor();};
 await page.goto(base+'/releases');
 const summary=page.locator('.site-builder-release-summary');
 const counts=summary.getByRole('list',{name:'Checked release contents'});
 assert.match(await counts.innerText(),/2 pages included/);
 assert.doesNotMatch(await counts.innerText(),/Page changes/);
 const firstStep=summary.getByRole('link',{name:'Preview pages first'});
 const contrast=await firstStep.evaluate(el=>{
  const luminance=color=>color.match(/\d+/g).slice(0,3).reduce((sum,v,i)=>{
   const channel=Number(v)/255;
   return sum+[.2126,.7152,.0722][i]*(channel<=.04045?channel/12.92:((channel+.055)/1.055)**2.4);
  },0);
  const style=getComputedStyle(el),text=luminance(style.color),background=luminance(style.backgroundColor);
  return (Math.max(text,background)+.05)/(Math.min(text,background)+.05);
 });
 assert.ok(contrast>=4.5,`Review action contrast ${contrast}`);
 await firstStep.press('Enter');
 await page.waitForURL(url=>url.hash==='#release-saved-pages');
 assert.equal(await page.locator('#release-saved-pages').evaluate(el=>el===document.activeElement),true);
 if(width===390)assert.equal(await page.locator('[data-release-views]').isVisible(),false);
 else await page.locator('#release-page-list[data-view="1200"][aria-busy=false]').waitFor();
 if(process.env.BUILDER_RELEASE_SCREENSHOTS){
  mkdirSync(process.env.BUILDER_RELEASE_SCREENSHOTS,{recursive:true});
  await summary.screenshot({path:resolve(process.env.BUILDER_RELEASE_SCREENSHOTS,`review-${width}.png`)});
 }
 const steps=page.getByRole('navigation',{name:'Publishing steps',exact:true});
 for(const [label,id] of [['Edit redirect draft','redirect-draft'],['Jump to saved link checks','saved-link-checks'],['Review checked release','checked-release-confirmation']]){
  const link=steps.getByRole('link',{name:label,exact:true});
  assert.ok((await link.boundingBox()).height>=44);
  await link.press('Enter');await page.waitForURL(url=>url.hash==='#'+id);
  assert.equal(await page.locator('#'+id).evaluate(el=>el===document.activeElement),true);
 }
 const contactSelection=page.locator('.release-review-pages li').filter({has:page.getByText('Contact',{exact:true})}).locator('[data-release-page-state]');
 assert.equal(await contactSelection.count(),0);
 assert.equal(results.at(-1).selected,null,'Navigating between review stages did not select a release.');
 await page.getByLabel('I approve selecting this reviewed release.').check();await submit(page.getByRole('button',{name:'Publish checked release'}),true);
 await page.getByRole('status').waitFor();const first=results.at(-1).selected;assert.ok(first);
 assert.equal(await contactSelection.getAttribute('data-release-page-state'),'matches');
 assert.match(await contactSelection.innerText(),/matches the selected release/);
 assert.match(await counts.innerText(),/2 pages included/);
 assert.doesNotMatch(await counts.innerText(),/Page changes/);
 assert.equal(await summary.getByRole('status').innerText(),'Checked release selected');
 assert.equal(await summary.getByRole('link',{name:'View launch checklist'}).getAttribute('href'),'/services/10#site-health');
 assert.match(await summary.innerText(),/deploying the live site are separate steps/);
 await page.goto(base+'/releases');
 assert.equal(await summary.getByRole('status').count(),0);
 assert.equal(await summary.getByText('This version is already selected').isVisible(),true);
 await liveRenameState('/contact','/reach',false);
 await call({method:'GET',path:'/services/10/builder/releases',fixtureHomepageMarker:'duplicate'});
 await page.goto(base+'/releases');
 await page.getByText(/Choose exactly one saved homepage at/).waitFor();
 assert.equal(await counts.count(),0);
 assert.equal(await summary.getByRole('link',{name:'See what needs fixing'}).getAttribute('href'),'#saved-link-checks');
 assert.equal(await page.getByRole('button',{name:'Publish checked release'}).count(),0);
 assert.equal(results.at(-1).selected.id,first.id);
 await liveRenameState('/contact','/reach',false);
 await call({method:'GET',path:'/services/10/builder/releases',fixtureHomepageMarker:'normal'});
 await page.goto(base+'/releases');
 await page.getByRole('button',{name:'Publish checked release'}).waitFor();
 assert.equal(results.at(-1).selected.id,first.id);
 const contactPreview=page.getByRole('link',{name:/^Preview saved Contact/});
 const originalPreview=await contactPreview.getAttribute('href');
 assert.match(originalPreview,/^\/services\/10\/builder\/pages\/2\/preview\?reviewed_revision=\d+$/);
 const preview=await scenario.newPage();
 const firstPreviewResponse=await preview.goto(new URL(originalPreview,base).href);
 assert.equal(firstPreviewResponse.status(),200);
 assert.equal(results.at(-1).selected.id,first.id);
 const [editor]=await Promise.all([page.waitForEvent('popup'),page.getByRole('link',{name:'Edit page Contact (new tab)'}).press('Enter')]);
 await editor.waitForURL(base+'/pages/2');
 await editor.close();
 await page.goto(base+'/pages/2');await page.locator('[name=slug]').fill('/reach');
 // The fixture's redirect GET must commit before the next navigation.
 const previousRevision=await page.locator('[name=access_revision]').inputValue();
 const [saved] = await Promise.all([
  page.waitForResponse(r=>r.url()===base+'/pages/2'&&r.request().method()==='GET'),
  page.locator('#builder-save-button').click(),
 ]);
 assert.equal(saved.status(),200);
 await page.waitForFunction(previous=>{
  const field=document.querySelector('[name=access_revision]');
  return field && field.value!==previous;
 },previousRevision);
 assert.equal(await page.locator('[name=slug]').inputValue(),'/reach');
 const stalePreviewResponse=await preview.goto(new URL(originalPreview,base).href);
 assert.equal(stalePreviewResponse.status(),409);
 await preview.getByRole('heading',{name:'Saved preview changed'}).waitFor();
 assert.equal(results.at(-1).selected.id,first.id);
 const pinUrl=new URL(originalPreview,base);
 const pinQuery=Object.fromEntries(pinUrl.searchParams);
 const foreign=await call({method:'GET',path:pinUrl.pathname,query:pinQuery,customer:2});
 assert.notEqual(foreign.status,200);assert.doesNotMatch(foreign.body,/Saved preview changed/);
 const invalid=await call({method:'GET',path:pinUrl.pathname,query:{reviewed_revision:['1']}});
 assert.equal(invalid.status,400);
 const font=await call({method:'GET',path:pinUrl.pathname,query:{...pinQuery,preview_font:'a'.repeat(64)+'.woff2'}});
 assert.equal(font.status,404);assert.equal(font.body,'');
 await preview.getByRole('link',{name:'Reopen the release review'}).press('Enter');
 await preview.waitForURL(url=>url.hash==='#release-saved-pages');
 const currentPreview=await preview.getByRole('link',{name:/^Preview saved Contact/}).getAttribute('href');
 assert.notEqual(currentPreview,originalPreview);
 assert.equal((await preview.goto(new URL(currentPreview,base).href)).status(),200);
 await preview.close();
 await page.goto(base+'/releases');await page.getByLabel('Suggested address change',{exact:true}).waitFor();
 assert.equal(await contactSelection.getAttribute('data-release-page-state'),'different');
 assert.match(await counts.innerText(),/0 added · 1 updated · 0 removed/);
 assert.match(await contactSelection.innerText(),/different saved version at \/contact/);
 await openRedirects();
 const textarea=page.getByLabel('Same-site redirects',{exact:true});
 await textarea.fill('/earlier  ->  /');
 const suggestion=page.getByLabel('Suggested address change',{exact:true});
 await suggestion.selectOption({label:'/contact -> /reach'});
 const stage=page.getByRole('button',{name:'Add to unsaved redirects',exact:true});
 const choice=await suggestion.inputValue();
 for(const denial of [{_csrf:'wrong'},{_csrf:'publication-fixture-token',customer:2}]){
  const rejected=await call({method:'POST',path:'/services/10/builder/releases',customer:denial.customer,form:{_csrf:denial._csrf,action:'stage_suggestion',revision:results.at(-1).revision,suggestion:choice,redirects:'/earlier  ->  /'}});
  assert.notEqual(rejected.status,200);assert.equal(rejected.revision,results.at(-1).revision);
 }
 const revisionBefore=results.at(-1).revision, auditsBefore=results.at(-1).audits;
 await submit(stage,true);
 await page.getByRole('link',{name:'Save or discard unsaved redirects'}).waitFor();
 assert.equal(await summary.getByText('Your redirect edits are unsaved').isVisible(),true);
 assert.equal(await textarea.inputValue(),'/earlier  ->  /\n/contact -> /reach');
 assert.equal(results.at(-1).revision,revisionBefore);
 assert.equal(results.at(-1).audits,auditsBefore);
 assert.equal(results.at(-1).selected.id,first.id);
 assert.equal(await page.getByRole('button',{name:'Publish checked release'}).count(),0);
 await liveRenameState('/contact','/reach',false);
 assert.equal(await page.locator('.release-review-select details').count(),0);
 const fresh=await call({method:'GET',path:'/services/10/builder/releases'});
 assert.equal(fresh.revision,revisionBefore);
 assert.doesNotMatch(fresh.body,/earlier/);
 await submit(page.getByRole('button',{name:'Save redirect draft',exact:true}),true);
 await page.getByRole('status').waitFor();
 await page.getByText('Check address changes (2)',{exact:true}).press('Enter');
 assert.match(await page.locator('.release-review-select details').innerText(),/\/contact redirects to \/reach/);
 assert.equal(results.at(-1).selected.id,first.id);
 await liveRenameState('/contact','/reach',false);
 await page.getByLabel('I approve selecting this reviewed release.').check();await submit(page.getByRole('button',{name:'Publish checked release'}));await page.getByRole('status').waitFor();const second=results.at(-1).selected;assert.notEqual(second.id,first.id);
 assert.equal(await contactSelection.getAttribute('data-release-page-state'),'matches');
 assert.ok(second.files['reach/index.html']);assert.ok(!second.files['contact/index.html']);
 await liveRenameState('/reach','/contact',true);
 await openRedirects();await page.getByLabel('Same-site redirects',{exact:true}).fill('/contact -> /');await page.getByLabel('Leave out Contact (/reach)',{exact:true}).check();await submit(page.getByRole('button',{name:'Save redirect draft',exact:true}));await page.getByRole('status').waitFor();assert.equal(results.at(-1).selected.id,second.id);
 await openRedirects();
 const beforeRestore=results.at(-1);
 const restoreRules=page.getByLabel('Same-site redirects',{exact:true});
 const omittedContact=page.getByLabel('Leave out Contact (/reach)',{exact:true});
 await restoreRules.fill('/unsaved-restore-example -> /');
 await omittedContact.uncheck();
 for(const confirmation of [undefined,'yes',['1']]){
  const refused=await call({method:'POST',path:'/services/10/builder/releases',form:{
   _csrf:'publication-fixture-token',revision:beforeRestore.revision,action:'revert',
   redirects:'/unsaved-restore-example -> /',omitted:[],restore_confirm:confirmation,
  }});
  assert.equal(refused.status,409,'Restore must be refused without an explicit confirmation');
  assert.equal(refused.revision,beforeRestore.revision);
  assert.equal(refused.audits,beforeRestore.audits);
  assert.equal(refused.selected.id,second.id);
  assert.match(refused.body,/\/unsaved-restore-example/);
 }
 const openRestore=async()=>{
   await page.waitForLoadState('load');
   const disclosure=page.locator('#redirect-restore-options');
   if(await disclosure.getAttribute('open')===null){
    const summary=disclosure.locator('summary');
    await summary.focus();
    await summary.and(page.locator(':focus')).waitFor({state:'visible'});
    await page.keyboard.press('Enter');
   }
   await page.locator('#redirect-restore-options[open]').waitFor({state:'visible'});
 };
 await openRestore();
 const restoreButton=page.getByRole('button',{name:'Restore selected redirect draft',exact:true});
 const restoreTarget=new URL(await restoreButton.getAttribute('formaction'),page.url()).hash;
 assert.ok(restoreTarget,'The restore form should return to its review instructions.');
 await submit(restoreButton,true);
 assert.equal(results.at(-1).status,409);
 assert.equal(results.at(-1).revision,beforeRestore.revision);
 assert.equal(await restoreRules.inputValue(),'/unsaved-restore-example -> /');
 assert.equal(await omittedContact.isChecked(),false);
 assert.match(await page.getByRole('alert').innerText(),/Confirm that you want to replace/);
 // On a rejected native POST, the revision is unchanged. The browser
 // can move focus to the fragment after the alert becomes readable.
 // Confirm that handoff before the keyboard reopens the disclosure.
 await page.waitForURL(url=>url.hash===restoreTarget);
 await page.locator(restoreTarget+':focus').waitFor({state:'visible'});
 await openRestore();
 await page.getByRole('checkbox',{name:'Replace my current redirect draft and page exclusions.'}).check();
 await submit(restoreButton,true);await page.getByRole('status').waitFor();await openRedirects();
 assert.equal(results.at(-1).revision,beforeRestore.revision+1);
 assert.equal(results.at(-1).selected.id,second.id);
 assert.equal(await restoreRules.inputValue(),'/earlier  ->  /\n/contact -> /reach');
 await openRedirects();await page.getByLabel('Same-site redirects',{exact:true}).fill('/contact -> /\n/reach -> /');await page.getByLabel('Leave out Contact (/reach)',{exact:true}).check();await submit(page.getByRole('button',{name:'Save redirect draft',exact:true}));await page.getByRole('status').waitFor();
 assert.match(await counts.innerText(),/0 added · 0 updated · 1 removed/);
 await page.getByLabel('I approve selecting this reviewed release.').check();await submit(page.getByRole('button',{name:'Publish checked release'}));await page.getByRole('status').waitFor();assert.ok(!results.at(-1).selected.files['reach/index.html']);assert.ok(!results.at(-1).selected.files['sitemap.xml'].includes('/reach'));
 assert.equal(await contactSelection.getAttribute('data-release-page-state'),'absent');
 assert.match(await contactSelection.innerText(),/Not in the selected release/);
 const removed=await publicGet('/reach/');assert.equal(removed.status,308);assert.equal(removed.headers.Location,publicOrigin+'/');
 await page.getByText('Previous releases and withdrawal',{exact:true}).click();await page.getByLabel('Release',{exact:true}).selectOption(first.id);await page.getByLabel('I approve selecting this previous release.').check();await submit(page.getByRole('button',{name:'Select previous release'}),true);await page.getByRole('status').waitFor();assert.equal(results.at(-1).selected.id,first.id);
 assert.equal(await contactSelection.getAttribute('data-release-page-state'),'different');
 assert.match(await contactSelection.innerText(),/different saved version at \/contact/);
 await liveRenameState('/contact','/reach',false);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 const dir=process.env.BUILDER_RELEASE_SCREENSHOTS;if(dir){mkdirSync(dir,{recursive:true});await page.screenshot({path:resolve(dir,`publication-${width}.png`),fullPage:true});}
 const before=results.at(-1);const denied=await call({method:'POST',path:'/services/10/builder/releases',form:{_csrf:'wrong',action:'save',revision:before.revision,redirects:'/x -> /'}});assert.equal(denied.status,409);assert.equal(denied.revision,before.revision);assert.equal(denied.selected.id,first.id);
 const revoked=await call({method:'POST',path:'/services/10/builder/releases',active:false,form:{_csrf:'publication-fixture-token',action:'save',revision:before.revision,redirects:'/x -> /'}});assert.equal(revoked.status,409);assert.equal(revoked.selected.id,first.id);assert.equal(revoked.revision,before.revision);
 assert.equal((await call({method:'GET',path:'/services/10/builder/releases',customer:2})).status,404);
 const deletion=await call({method:'GET',path:'/services/10/builder/releases',active:true,removeSyntheticContactDraft:true});
 assert.equal(deletion.selected.id,first.id);
 await page.goto(base+'/releases');
 const previous=page.getByRole('region',{name:'Previous pages still in the selected release',exact:true});
 assert.match(await previous.innerText(), /\/contact:\s*No checked replacement is ready to review/);
 assert.equal(results.at(-1).audits,deletion.audits);
 assert.equal((await publicGet('/contact/')).status,200,'Only selecting a new release can retire the old route.');
 const redirectOptions=previous.getByRole('link',{name:'Review redirect options',exact:true});
 assert.ok((await redirectOptions.boundingBox()).height>=44);
 await redirectOptions.press('Enter');
 await page.waitForURL(url=>url.hash==='#redirect-draft');
 assert.equal(await page.locator('#redirect-draft').evaluate(el=>el===document.activeElement),true);
 await openRedirects();await page.getByLabel('Same-site redirects',{exact:true}).fill('');
 await submit(page.getByRole('button',{name:'Save redirect draft',exact:true}),true);
 await page.getByRole('status').waitFor();
 assert.match(await previous.innerText(), /\/contact:\s*The next checked release has no page or redirect/);
 await openRedirects();await page.getByLabel('Same-site redirects',{exact:true}).fill('/contact -> /');
 await submit(page.getByRole('button',{name:'Save redirect draft',exact:true}),true);
 await page.getByRole('status').waitFor();
 assert.match(await previous.innerText(), /\/contact:\s*The next checked release redirects to \//);
 assert.equal(results.at(-1).selected.id,first.id);
 assert.equal((await publicGet('/contact/')).status,200);
 await page.getByLabel('I approve selecting this reviewed release.').check();
 await submit(page.getByRole('button',{name:'Publish checked release'}),true);
 assert.equal(await previous.count(),0);
 const redirected=await publicGet('/contact/');
 assert.equal(redirected.status,308);
 assert.equal(redirected.headers.Location,publicOrigin+'/');
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 assert.deepEqual(unexpected,[]);
});

test('no selected release preserves the redirect draft and the link checks remain reachable without JavaScript', async t => {
 const call=bridge(t), origin='https://platform.example.test', release='/services/10/builder/releases';
 const ctx=await browser.newContext({viewport:{width:390,height:900},javaScriptEnabled:false});
 t.after(()=>ctx.close());const methods=[];
 await ctx.route('**/*',async route=>{
  const request=route.request(),url=new URL(request.url());
  if(url.origin===origin&&url.pathname.startsWith('/assets/scenes/'))return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
  if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
  if(url.origin!==origin)return route.abort();
  if (request.method() === 'GET' && url.pathname === '/assets/builder-visitor-paths.css') {
      return route.fulfill({contentType: 'text/css', body: readFileSync(new URL('../../public/assets/builder-visitor-paths.css', import.meta.url))});
  }
  if(url.pathname==='/assets/app.css')return route.fulfill({contentType:'text/css',body:styles});
  if(['/assets/builder-website-preview.css','/assets/builder-release-pages.css'].includes(url.pathname))return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
  if(url.pathname === '/assets/panel-product.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url)) });
  if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
  assert.equal(url.pathname,release);methods.push(request.method());
  const response=await call({method:request.method(),path:release,form:{}});
  return route.fulfill({status:response.status,contentType:'text/html',body:response.body});
 });
 const original=await call({method:'GET',path:release});
 assert.equal(original.selected,null);
 const rules='/previous-contact -> /contact';
 const saved=await call({method:'POST',path:release,form:{_csrf:'publication-fixture-token',action:'save',revision:original.revision,redirects:rules}});
 assert.equal(saved.status,200);
 assert.equal(saved.revision,original.revision+1);
 const rejected=await call({method:'POST',path:release,form:{_csrf:'publication-fixture-token',action:'revert',revision:saved.revision,redirects:rules,restore_confirm:'1'}});
 assert.equal(rejected.status,409);
 assert.equal(rejected.revision,saved.revision);
 assert.equal(rejected.audits,saved.audits);
 assert.equal(rejected.selected,null);
 assert.match(rejected.body,/saved redirect draft was not changed/);
 const page=await ctx.newPage();await page.goto(origin+release);
 assert.equal(await page.locator('#redirect-draft-options').getAttribute('open'),null);
 await page.getByText('Redirect draft and page exclusions',{exact:true}).press('Enter');
 assert.equal(await page.getByLabel('Same-site redirects',{exact:true}).inputValue(),rules);
 assert.equal(await page.getByRole('button',{name:'Restore selected redirect draft',exact:true}).count(),0);
 assert.ok(await page.getByText('There is no verified selected release to restore from.',{exact:false}).isVisible());
 assert.ok(await page.getByRole('button',{name:'Save redirect draft',exact:true}).isVisible());
 const jump=page.getByRole('link',{name:'Jump to saved link checks',exact:true});
 for(let i=0;i<45&&!(await jump.evaluate(el=>el===document.activeElement));i++)await page.keyboard.press('Tab');
 assert.ok(await jump.evaluate(el=>el===document.activeElement&&el.matches(':focus-visible')&&el.getBoundingClientRect().height>=44));
 await page.keyboard.press('Enter');
 await page.waitForURL(origin+release+'#saved-link-checks');
 const heading=page.getByRole('heading',{name:'Saved link checks',exact:true});
 assert.ok(await heading.evaluate(el=>el===document.activeElement));
 assert.deepEqual(methods,['GET']);
 assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
});

test('Builder homepage needs explicit confirmation before the native form submits', async t => {
    const pageContext = await browser.newContext({viewport: {width: 390, height: 850}, javaScriptEnabled: false});
    t.after(() => pageContext.close());
    const posts = [];
    await pageContext.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        assert.equal(url.origin, 'https://builder-homepage.example.test');
        if (url.pathname === '/favicon.ico') return route.fulfill({status: 204});
        if (request.method() === 'POST') {
            assert.equal(url.pathname, '/services/317/builder/unpublish');
            posts.push(Object.fromEntries(new URLSearchParams(request.postData())));
            return route.fulfill({contentType:'text/html',body:'<h1>Fixture accepted the confirmation</h1>'});
        }
        assert.equal(request.method(), 'GET');
        const content = execFileSync(process.env.PHP_BINARY || 'php', [
            fileURLToPath(new URL('./builder-unpublish-fixture.php',import.meta.url)),
            url.searchParams.get('mode') || 'published',
        ], {encoding:'utf8'});
        return route.fulfill({contentType:'text/html',body:content});
    });
    const page = await pageContext.newPage();
    await page.goto('https://builder-homepage.example.test/');
    const disclose = page.getByText('Unpublish Builder homepage', {exact:true});
    const submit = page.getByRole('button',{name:'Unpublish homepage',exact:true});
    assert.equal(await submit.isVisible(), false);
    await disclose.press('Enter');
    await submit.press('Enter');
    const confirm = page.getByRole('checkbox',{name:'I want to unpublish the Builder homepage'});
    assert.equal(await confirm.evaluate(el=>el===document.activeElement && el.validity.valueMissing),true);
    assert.equal(posts.length,0);
    await confirm.press('Space');
    await submit.press('Enter');
    await page.getByRole('heading',{name:'Fixture accepted the confirmation'}).waitFor();
    assert.deepEqual(posts,[{_csrf:'synthetic-builder-homepage-token',confirm_unpublish:'1'}]);
    for(const mode of ['checked','draft']){
        await page.goto('https://builder-homepage.example.test/?mode='+mode);
        assert.equal(await disclose.count(),0);
        // Empty pages keep creation primary; release review remains a deliberate same-site task.
        assert.equal(await page.getByRole('link',{name:'Publish reviewed release',exact:true}).count(),0);
        const review=page.getByRole('link',{name:'Redirects and publish review',exact:true});
        assert.equal(await review.count(),1);
        assert.equal(await review.getAttribute('href'),'/services/317/builder/releases');
        assert.equal(await page.getByRole('button',{name:'Publish website',exact:true}).count(),0);
    }
});

test('open a saved Builder draft directly from the overview by keyboard without changing publication', async t=>{
 const call=bridge(t),ctx=await browser.newContext({viewport:{width:390,height:850},javaScriptEnabled:false});
 t.after(()=>ctx.close());
 const origin='https://platform.example.test',base='/services/10/builder';
 const previewPath=base+'/pages/2/preview';
 const requests=[];
 await ctx.route('**/*',async route=>{
  const req=route.request(),url=new URL(req.url());
  if(url.origin==='https://platform.example.test'&&url.pathname.startsWith('/assets/scenes/'))return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
  if(url.hostname==='cdn.jsdelivr.net') return route.fulfill({contentType:'text/css',body:bootstrap});
  assert.equal(url.origin,origin);
  if(url.pathname==='/assets/app.css') return route.fulfill({contentType:'text/css',body:styles});
  if(url.pathname === '/assets/panel-product.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url)) });
  if(url.pathname.startsWith('/assets/')||url.pathname==='/favicon.ico') return route.fulfill({status:204});
  assert.equal(req.method(),'GET');
  assert.ok([base,previewPath].includes(url.pathname),url.pathname);
  const result=await call({method:'GET',path:url.pathname});
  requests.push({path:url.pathname,result});
  return route.fulfill({status:result.status,contentType:'text/html',body:result.body});
 });
 const page=await ctx.newPage();
 const overview=await page.goto(origin+base);
 assert.equal(overview.status(),200);
 const tools=page.locator('.builder-tools-panel');
 await tools.locator(':scope>summary').press('Enter');
 await page.getByText('Imports are unavailable on this site because it uses reviewed releases.',{exact:false}).waitFor();
 assert.equal(await page.getByLabel('Upload site export').count(),0);
 assert.equal(await page.getByRole('button',{name:'Queue import',exact:true}).count(),0);
 await page.getByText('No imports uploaded yet.',{exact:true}).waitFor();
 const shortcut=page.getByRole('link',{name:'Preview saved draft: Contact (new tab)',exact:true});
 assert.equal(await shortcut.getAttribute('href'),previewPath);
 assert.equal(await shortcut.getAttribute('rel'),'noopener noreferrer');
 assert.ok((await shortcut.boundingBox()).height>=44);
 const [tab]=await Promise.all([ctx.waitForEvent('page'),shortcut.press('Enter')]);
 await tab.waitForURL(origin+previewPath);
 await tab.getByRole('heading',{name:'Contact',exact:true}).waitFor();
 assert.equal(page.url(),origin+base);
 assert.equal(requests.length,2);
 const before=requests[0].result,after=requests[1].result;
 assert.equal(after.status,200);
 assert.deepEqual(after.pages,before.pages);
 assert.equal(after.audits,before.audits);
 assert.deepEqual(after.selected,before.selected);
 const foreign=await call({method:'GET',path:previewPath,customer:2});
 assert.notEqual(foreign.status,200);
});

test('Builder page filters reset from an empty result without navigation', async t=>{
 const call=bridge(t),ctx=await browser.newContext({viewport:{width:390,height:850}});
 t.after(()=>ctx.close());
 const url='https://platform.example.test/services/10/builder';
 let reads=0;
 await ctx.route('**/*',async route=>{
  const request=route.request(), target=new URL(request.url());
  if(target.hostname==='cdn.jsdelivr.net')return route.fulfill({contentType:'text/css',body:bootstrap});
  if(target.pathname==='/assets/app.css')return route.fulfill({contentType:'text/css',body:styles});
  if(target.pathname === '/assets/panel-product.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url)) });
  if(target.pathname.startsWith('/assets/')||target.pathname==='/favicon.ico') return route.fulfill({status:204});
  assert.equal(request.url(),url);
  assert.equal(request.method(),'GET');
  const result=await call({method:'GET',path:target.pathname});
  reads++;
  return route.fulfill({status:result.status,contentType:'text/html',body:result.body});
 });
 const page=await ctx.newPage(); await page.goto(url);
 const search=page.getByRole('searchbox',{name:'Find by title or slug'});
 const quality=page.getByLabel('Draft quality');
 const clear=page.getByRole('button',{name:'Clear filters'});
 const contact=page.getByRole('row').filter({hasText:'Contact'});
 assert.equal(await clear.isDisabled(),true);
 assert.ok(await contact.isVisible());
 const refine=page.getByRole('button',{name:'Filters',exact:true});
 assert.equal(await refine.getAttribute('aria-expanded'),'false');
 await refine.press('Enter');
 await quality.selectOption('warnings');
 await page.getByRole('button',{name:'Filters (1)',exact:true}).press('Enter');
 assert.ok(await quality.isHidden());
 await search.fill('not a saved page');
 assert.equal(await page.locator('#builder-page-filter-state').innerText(),'No pages match these filters.');
 assert.equal(await contact.count(),0);
 assert.ok((await clear.boundingBox()).height>=44);
 await clear.press('Enter');
 assert.equal(await search.inputValue(),'');
 assert.equal(await quality.inputValue(),'');
 assert.ok(await search.evaluate(el=>document.activeElement===el));
 assert.ok(await contact.isVisible());
 assert.equal(await clear.isDisabled(),true);
 assert.equal(reads,1);
 assert.equal(page.url(),url);
});

test('Builder page filters submit and reopen the same private results on a phone without JavaScript', async t=>{
 const call=bridge(t),ctx=await browser.newContext({viewport:{width:320,height:850},javaScriptEnabled:false});
 t.after(()=>ctx.close());
 const base='https://platform.example.test/services/10/builder';
 const seen=[];
 await ctx.route('**/*',async route=>{
   const request=route.request(),url=new URL(request.url());
   if(url.hostname==='cdn.jsdelivr.net')return route.fulfill({contentType:'text/css',body:bootstrap});
   if(url.pathname==='/assets/app.css')return route.fulfill({contentType:'text/css',body:styles});
   if(['block-studio.css','panel-product.css'].includes(url.pathname.split('/').pop())){
     return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url),'utf8')});
   }
   if(url.pathname.startsWith('/assets/')||url.pathname==='/favicon.ico')return route.fulfill({status:204});
   assert.equal(url.origin+url.pathname,base);assert.equal(request.method(),'GET');
   const result=await call({method:'GET',path:url.pathname,query:Object.fromEntries(url.searchParams)});
   seen.push(result);return route.fulfill({status:result.status,contentType:'text/html',body:result.body});
 });
 const page=await ctx.newPage();await page.goto(base);
 const initial=seen[0], rows=page.locator('.builder-page-row:visible');
 assert.ok(await rows.count()>1);
 const warningLink=page.getByRole('link',{name:'Show pages with warnings'});
 await Promise.all([page.waitForURL(base+'?page_quality=warnings#builder-pages-heading'),warningLink.press('Enter')]);
 assert.ok(await rows.count()>0);
 for(const row of await rows.all()) {
   assert.equal(await row.getAttribute('data-page-quality'),'warnings');
   await row.locator('summary').press('Enter');
   assert.ok(await row.locator('details li').first().isVisible());
 }
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 const search=page.getByLabel('Find by title or slug',{exact:true});
 const quality=page.getByLabel('Draft quality',{exact:true});
 await search.fill('contact');await quality.selectOption('warnings');
 const expected=base+'?page_search=contact&page_quality=warnings#builder-pages-heading';
 await Promise.all([page.waitForURL(expected),page.getByRole('button',{name:'Apply page filters'}).press('Enter')]);
 assert.equal(await rows.count(),1);assert.match(await rows.first().innerText(),/Contact/);
 assert.equal(await page.locator('#builder-pages-heading').evaluate(el=>el===document.activeElement),true);
 await page.reload();
 assert.equal(await search.inputValue(),'contact');assert.equal(await quality.inputValue(),'warnings');assert.equal(await rows.count(),1);
 await search.fill('unknown-page');
 await page.getByRole('button',{name:'Apply page filters'}).press('Enter');
 await page.getByRole('status').filter({hasText:'No pages match these filters.'}).waitFor();
 assert.equal(await rows.count(),0);
 await Promise.all([page.waitForURL(base+'#builder-pages-heading'),page.getByRole('link',{name:'Clear filters',exact:true}).press('Enter')]);
 assert.equal(await search.inputValue(),'');assert.ok(await rows.count()>1);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 for(const result of seen){assert.deepEqual(result.pages,initial.pages);assert.equal(result.audits,initial.audits);assert.deepEqual(result.selected,initial.selected);}
 const denied=await call({method:'GET',path:'/services/10/builder',query:{page_search:'contact',page_quality:'warnings'},customer:2});
 assert.notEqual(denied.status,200);
});
