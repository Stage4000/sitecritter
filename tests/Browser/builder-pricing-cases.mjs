import assert from 'node:assert/strict';

export function registerPricingCases({test,environment,newPage,addBlock,keyboard,geometry,origin,base}) {
 const stack=async page=>JSON.parse(await page.locator('[data-stack-input]').inputValue());
 const openPackage=async(page,n)=>{const details=page.locator('.studio-pricing .studio-entry').nth(n-1);if(!await details.evaluate(e=>e.open))await details.locator(':scope>summary').click();return details;};
 async function fillPackage(e) {
  const card=await addBlock(e,'pricing');
  await card.getByLabel('Heading',{exact:true}).fill('Workshop packages');
  await card.getByLabel('Introduction (optional)',{exact:true}).fill('Choose the session that suits your group.');
  await card.getByLabel('Package 1 name',{exact:true}).fill('Starter <session>');
  await card.getByLabel('Package 1 price',{exact:true}).fill('$49');
  await card.getByLabel('Package 1 price note (optional)',{exact:true}).fill('one-time');
  await card.getByLabel('Package 1 features (one per line, up to 12)',{exact:true}).fill('One practical session\nA take-home guide\n\n');
  assert.deepEqual((await stack(e.page))[0].plans[0].features,['One practical session','A take-home guide']);
  await card.getByLabel('Highlight package 1',{exact:true}).check();
  await card.getByLabel('Package 1 badge (optional)',{exact:true}).fill('Small groups');
  await card.getByText('Optional package link',{exact:true}).click();
  await card.getByLabel('Package 1 button text',{exact:true}).fill('Ask & book');
  await card.getByLabel('Package 1 button link',{exact:true}).fill('/contact');
  return card;
 }
 async function openSavedPricing(page) {
  // This suite exercises the page form. Content now opens the visual workspace.
  await page.locator('#block-studio').scrollIntoViewIfNeeded();
  const card=page.locator('.studio-card').first();if(!await card.evaluate(el=>el.open))await card.locator(':scope>summary').click();
 }
 async function save(e) {
  const inline=await e.page.locator('#builder-editor-form').getAttribute('data-inline-active')==='true';
  if(inline){
   const response=e.page.waitForResponse(r=>r.request().method()==='POST');await keyboard(e.page,e.page.locator('#builder-save-button'));await response;
   await e.page.waitForFunction(()=>document.getElementById('builder-save-status').textContent==='Draft saved');assert.equal(e.posts.at(-1).status,200);
  }else{
   // Reaching Save by keyboard may first visit its in-page anchor. Only the form's POST confirms a save.
   const action=await e.page.locator('#builder-editor-form').evaluate(form=>form.action);
   const posted=e.page.waitForResponse(r=>r.request().method()==='POST'&&r.url()===action);
   await keyboard(e.page,e.page.locator('#builder-save-button'));await posted;
   assert.ok([302,303].includes(e.posts.at(-1).status));
   await e.page.waitForURL(new URL(e.posts.at(-1).headers.Location,origin).href);
   await e.page.locator('#builder-editor-form').waitFor();
  }
  return new URL(e.page.url()).pathname;
 }
 async function publish(e) {
  await e.page.goto(origin+base+'/releases');
  const form=e.page.locator('.release-review-select');
  await form.getByRole('checkbox').check();
  await Promise.all([e.page.waitForNavigation({waitUntil:'load'}),keyboard(e.page,form.getByRole('button',{name:'Publish checked release',exact:true}))]);
  assert.equal(e.posts.at(-1).status,200);assert.ok(e.posts.at(-1).selectedId);
  return e.posts.at(-1).selectedId;
 }
 async function served(e,price) {
  const r=await e.fixture({public:true,path:'/packages/'});assert.equal(r.status,200);
  const html=Buffer.from(r.bodyBase64,'base64').toString();assert.ok(html.includes(price));assert.ok(html.includes('Starter &lt;session&gt;'));assert.ok(!html.includes('authoring-release-token'));
  const head=await e.fixture({public:true,path:'/packages/',method:'HEAD'});assert.equal(head.status,200);assert.equal(head.bodyBase64,'');
  return html;
 }
 for(const[width,theme]of[[320,'dark'],[1440,'light']])test(`pricing cards author preview publish edit and rollback exact bytes at ${width}px ${theme}`,{timeout:120000},async t=>{
  const e=await environment(t,width,theme),{page}=e;await newPage(e,'/packages');const card=await fillPackage(e);assert.equal(e.posts.length,0);
  await card.getByText('Text styles',{exact:true}).click();
  await card.getByLabel('Heading style',{exact:true}).selectOption('display');
  await card.getByLabel('Introduction style',{exact:true}).selectOption('body');
  await card.getByText('Package 1 text styles',{exact:true}).click();
  await card.getByLabel('Package 1 name style',{exact:true}).selectOption('heading');
  await card.getByLabel('Package 1 price style',{exact:true}).selectOption('subheading');
  await card.getByLabel('Package 1 button text style',{exact:true}).selectOption('small');
  const editorSize=await page.locator('.studio-canvas.studio-pricing').evaluate(el=>{const s=getComputedStyle(el);return{copy:el.querySelector('.studio-copy').getBoundingClientRect().width,available:el.getBoundingClientRect().width-parseFloat(s.paddingLeft)-parseFloat(s.paddingRight)}});assert.ok(editorSize.copy>=editorSize.available-2);
  await geometry(e,'pricing-author');const saved=await save(e);assert.equal(e.posts.at(-1).selectedId,null);
  await page.getByRole('navigation',{name:'Page editing steps'}).getByRole('link',{name:'3. Saved preview',exact:true}).click();
  const preview=page.frameLocator('iframe[title="Page preview"]');await preview.getByRole('heading',{name:'Starter <session>',exact:true}).waitFor();
  assert.equal(await preview.getByRole('link',{name:'Ask & book',exact:true}).getAttribute('href'),'/contact');
  const documentRoot=preview.locator('html');
  assert.equal(await documentRoot.evaluate(el=>el.ownerDocument.URL),origin+saved+'/preview?embedded=1');
  await documentRoot.evaluate(el=>{el.style.fontSize='200%';});
  assert.equal(await documentRoot.evaluate(el=>el.scrollWidth<=innerWidth),true);
  assert.ok(await preview.getByText('Small groups',{exact:true}).isVisible());
  assert.equal(await preview.getByRole('heading',{name:'Workshop packages',exact:true}).getAttribute('data-text-style'),'display');
  assert.equal(await preview.getByRole('heading',{name:'Starter <session>',exact:true}).getAttribute('data-text-style'),'heading');
  assert.equal(await preview.getByText('$49',{exact:true}).getAttribute('data-text-style'),'subheading');
  assert.equal(await preview.getByRole('link',{name:'Ask & book',exact:true}).getAttribute('data-text-style'),'small');
  const first=await publish(e);const one=await served(e,'$49');
  assert.match(one,/<h2 data-text-style="display"[^>]+>Workshop packages/);
  assert.match(one,/<p class="builder-price-value" data-text-style="subheading"/);
  await page.goto(origin+saved);await openSavedPricing(page);await page.getByLabel('Package 1 price',{exact:true}).fill('$79');await save(e);assert.equal(await served(e,'$49'),one);
  const second=await publish(e);assert.notEqual(first,second);await served(e,'$79');
  const history=page.locator('details').filter({has:page.locator('button[value=rollback]')}).last();
  if(!await history.evaluate(el=>el.open))await keyboard(page,history.locator(':scope>summary'));
  await history.getByLabel('Release',{exact:true}).selectOption(first);await history.getByRole('checkbox',{name:'I approve selecting this previous release.',exact:true}).check();
  await Promise.all([page.waitForNavigation({waitUntil:'load'}),keyboard(page,history.getByRole('button',{name:'Select previous release',exact:true}))]);
  assert.equal(e.posts.at(-1).selectedId,first);assert.equal(await served(e,'$49'),one);
  await page.goto(origin+saved);await openSavedPricing(page);assert.equal(await page.getByLabel('Package 1 price',{exact:true}).inputValue(),'$79');
  await page.evaluate(()=>document.documentElement.style.fontSize='200%');await geometry(e,'pricing-saved200');
 });
 test('pricing package move remove Undo and Redo preserve the complete nested draft without saving',{timeout:60000},async t=>{
  const e=await environment(t,320,'dark'),{page}=e;await newPage(e,'/packages');const card=await fillPackage(e);
  await card.getByRole('button',{name:'Add package',exact:true}).click();await card.getByLabel('Package 2 name',{exact:true}).fill('Team');await card.getByLabel('Package 2 price',{exact:true}).fill('Request a quote');
  await card.getByRole('button',{name:'Move package 2 up',exact:true}).click();assert.equal((await stack(page))[0].plans[0].heading,'Team');
  await page.getByRole('button',{name:'Undo block change',exact:true}).click();assert.equal((await stack(page))[0].plans[0].heading,'Starter <session>');
  await page.getByRole('button',{name:'Redo block change',exact:true}).click();assert.equal((await stack(page))[0].plans[0].heading,'Team');
  await openPackage(page,1);await page.getByRole('button',{name:'Remove package 1',exact:true}).click();assert.equal((await stack(page))[0].plans.length,1);
  await page.getByRole('button',{name:'Undo block change',exact:true}).click();assert.equal((await stack(page))[0].plans.length,2);assert.equal(e.posts.length,0);
 });
 test('pricing six-package bound and incomplete drafts survive server validation without publication',{timeout:60000},async t=>{
  const e=await environment(t),{page}=e;await newPage(e,'/contact');let card=await fillPackage(e);
  for(let i=1;i<6;i++)await card.getByRole('button',{name:'Add package',exact:true}).click();
  assert.equal(await card.getByRole('button',{name:'Add package',exact:true}).isDisabled(),true);
  const before=await stack(page);await page.locator('#builder-save-button').click();await page.getByRole('alert').filter({hasText:'Your changes have not been confirmed saved'}).waitFor();
  assert.equal(e.posts.at(-1).status,422);assert.equal(e.posts.at(-1).selectedId,null);assert.deepEqual(await stack(page),before);
  await page.getByLabel('Page address',{exact:true}).fill('/packages');await save(e);assert.equal((await stack(page))[0].plans.length,6);
  await page.getByRole('navigation',{name:'Page editing steps'}).getByRole('link',{name:'3. Saved preview',exact:true}).click();
  const preview=page.frameLocator('iframe[title="Page preview"]');await preview.getByRole('heading',{name:'Starter <session>',exact:true}).waitFor();assert.equal(await preview.locator('.builder-price-card').count(),1);
 });
 test('pricing invalid links retain the original draft and require a corrected explicit save',{timeout:60000},async t=>{
  const e=await environment(t),{page}=e;await newPage(e,'/packages');const card=await fillPackage(e);await card.getByLabel('Package 1 button link',{exact:true}).fill('javascript:refused');
  await page.locator('#builder-save-button').click();await page.getByRole('alert').filter({hasText:'Your changes have not been confirmed saved'}).waitFor();assert.equal(e.posts.at(-1).status,422);
  assert.equal((await stack(page))[0].plans[0].button.url,'javascript:refused');
  await page.getByText('Optional package link',{exact:true}).click();await page.getByLabel('Package 1 button link',{exact:true}).fill('/contact');await save(e);assert.equal(e.posts.at(-1).selectedId,null);
 });
 test('pricing saved-stack fallback preserves all offers during a native metadata save without JavaScript',{timeout:45000},async t=>{
  const e=await environment(t,320,'dark',false),{page,fixture}=e;
  const block={type:'pricing',heading:'Packages',plans:[{heading:'Native kept package',price:'$49',features:['Kept feature'],button:{label:'Ask','url':'/contact'}}]};
  const r=await fixture({method:'POST',path:base+'/pages',form:{_csrf:'authoring-release-token',title:'Packages',slug:'/packages',content_mode:'blocks',block_stack_json:JSON.stringify([block])}});assert.ok([302,303].includes(r.status));
  await page.goto(new URL(r.headers.Location,origin).href);await page.getByLabel('Title',{exact:true}).fill('Metadata updated');await save(e);
  const input=JSON.parse(await page.locator('[data-stack-input]').inputValue());assert.equal(input[0].plans[0].price,'$49');assert.deepEqual(input[0].plans[0].features,['Kept feature']);
  // The fixture redirects via Refresh. Wait for the returned form to lay out before checking its guidance.
  await page.locator('[data-builder-stack-fallback]').waitFor({state:'visible'});
  assert.equal(await page.getByLabel('Title',{exact:true}).inputValue(),'Metadata updated');
  assert.equal(e.posts.at(-1).selectedId,null);assert.equal(e.posts.at(-1).releaseCount,0);
 });
 for(const[label,actor,status]of[['signed-out',null,401],['other-tenant',2,404],['staff',3,403]])test(`pricing ${label} refuses a drafted change without selecting a release`,{timeout:45000},async t=>{
  const e=await environment(t),{page}=e;await newPage(e,'/packages');await fillPackage(e);const saved=await save(e);await openSavedPricing(page);
  const before=await e.fixture({method:'GET',path:base});await page.getByLabel('Package 1 price',{exact:true}).fill('$79');await e.fixture({actor,method:'GET',path:base});
  const response=page.waitForResponse(r=>r.request().method()==='POST');await page.locator('#builder-save-button').click();await response;
  assert.equal(e.posts.at(-1).status,status);assert.equal(e.posts.at(-1).selectedId,null);assert.equal(e.posts.at(-1).releaseCount,0);assert.deepEqual(e.posts.at(-1).pages,before.pages);
  assert.equal(await page.getByLabel('Package 1 price',{exact:true}).inputValue(),'$79');assert.equal(new URL(page.url()).pathname,saved);
 });
}
