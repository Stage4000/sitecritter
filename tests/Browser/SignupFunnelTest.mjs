import { registerCatalogBudgetCases } from './catalog-budget-cases.mjs';
import { registerPublicLearningCases } from './public-learning-cases.mjs';
import { registerPlanChoiceCases } from './signup-plan-choice-cases.mjs';
import { registerEmailCatalogParentCases } from './email-catalog-parent-cases.mjs';
import { registerDesignReviewCases } from './design-review-cases.mjs';
import { registerPublicDesignCases } from './signup-design-cases.mjs';
import {test,before,after} from 'node:test';
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {createInterface} from 'node:readline';
import {readFileSync,mkdirSync} from 'node:fs';
import {fileURLToPath,pathToFileURL} from 'node:url';
import {resolve} from 'node:path';
import { registerPlanGuideCases } from './register-plan-guide-cases.mjs';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const origin='https://signup.example.test';
const css=readFileSync(new URL('../../public/assets/app.css',import.meta.url));
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});
after(async()=>browser?.close());

registerPlanChoiceCases({ environment, origin });
registerEmailCatalogParentCases(() => browser);
registerCatalogBudgetCases({ environment, origin, register, checkFit: page => noOverflow(page) });

async function environment(t,{width=390,theme='light',javascript=true,pilot='',outbound=''}={}) {
 const child=spawn(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./signup-funnel-fixture.php',import.meta.url)),pilot,outbound]);
 // Own the fixture before the first await. An absent handshake, a rejected
 // context or a failed page close must fail this case and release PHP.
 const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();
 let stderr='',context,pending=Promise.resolve();
 child.stderr.on('data',bytes=>stderr+=bytes);
 const completed=once(child,'close');
 async function bounded(task,stage) {
  let timer;
  try {
   return await Promise.race([task,new Promise((_,reject)=>{
    timer=setTimeout(()=>reject(new Error('Signup fixture stalled during '+stage)),5000);
   })]);
  } finally {
   clearTimeout(timer);
  }
 }
 t.after(async()=>{
  try {
   if(context) {
    try {
     for(const page of context.pages())await bounded(page.close(),'page close');
     await bounded(context.unrouteAll({behavior:'wait'}),'route drain');
    } finally {
     await bounded(context.close(),'context close');
    }
   }
  } finally {
   await pending;
   child.stdin.end();
   try {
    const [code]=await bounded(completed,'PHP exit');
    assert.equal(code,0,stderr);
   } finally {
    if(child.exitCode===null&&child.signalCode===null)child.kill();
   }
  }
 });
 async function response(stage) {
  const line=await bounded(lines.next(),stage);
  assert.equal(line.done,false,stderr);
  return JSON.parse(line.value);
 }
 assert.equal((await response('startup')).ready,true);
 const fixture=input=>{
  const next=pending.then(()=>{
   child.stdin.write(JSON.stringify(input)+'\n');
   return response(input.control?'fixture control':'request');
  });
  pending=next.catch(()=>{});
  return next;
 };
 context=await bounded(browser.newContext({
  viewport:{width,height:950},javaScriptEnabled:javascript,colorScheme:javascript?(theme==='light'?'dark':'light'):theme,
 }),'context creation');
 if(javascript)await context.addInitScript(theme=>localStorage.setItem('sitecritter:appearance',theme),theme);
 const requests=[],responses=[];
 await context.route('**/*',async route=>{
  const request=route.request(),url=new URL(request.url());
  if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
  assert.equal(url.origin,origin,'No external traffic');
  if (/^\/assets\/scenes\/sitecritter-(?:(?:builder|guide|workshop)-red-v2|account-doorway-v1|breakthrough-red-v1)-(?:512|1024|1536)\.webp$/.test(url.pathname)) return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
  if(url.pathname==='/assets/website-directory.css') return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
  if(url.pathname==='/assets/app.css')return route.fulfill({contentType:'text/css',body:css});
  if(url.pathname==='/assets/registration.js')return route.fulfill({contentType:'text/javascript',body:readFileSync(new URL('../../public/assets/registration.js',import.meta.url))});
  if(url.pathname === '/assets/panel-product.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url)) });
  if(url.pathname === '/assets/dashboard-billing.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/dashboard-billing.css', import.meta.url)) });
  if(url.pathname==='/assets/catalog-budget.js'||url.pathname==='/assets/catalog-inbox-estimate.js'||url.pathname==='/assets/auth-password-visibility.js')return route.fulfill({contentType:'text/javascript',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
  if(url.pathname==='/assets/sitecritter-guide-mascot.webp')return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
  if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
  if(['/assets/website-directory.js','/assets/saved-page-preview.js',
      '/assets/public-learning.css','/assets/public-showcase.css','/assets/public-showcase.js','/assets/design-comparison.css','/assets/design-comparison.js',
      '/assets/design-review.js','/assets/design-review.css','/assets/design-layout.js','/assets/design-layout-preview.js','/assets/design-layout-styles.js','/assets/builder-canvas-preview.js',
      '/assets/design-layout.css','/assets/design-layout-styles.css','/assets/design-sections.css','/assets/design-sections.webp'].includes(url.pathname)
    || /^\/assets\/builder-demos\/(start-[a-z-]+|[a-z]+-(hero|detail))\.webp$/.test(url.pathname)) {
   return route.fulfill({path:fileURLToPath(new URL('../../public'+url.pathname,import.meta.url))});
  }
  assert.ok((pilot === 'inbox-correction' && url.pathname === '/orders' && request.method() === 'POST')
    || ['/','/register','/login','/catalog','/websites','/dashboard','/forgot-password','/reset-password','/learn'].includes(url.pathname)
    || /^\/learn\/[a-z-]+$/.test(url.pathname) || /^\/designs\/[a-z-]+\/(?:preview|review)$/.test(url.pathname),url.pathname);
  const form=Object.fromEntries(new URLSearchParams(request.postData()||''));requests.push({method:request.method(),path:url.pathname,form});
  const r=await fixture({method:request.method(),path:url.pathname+url.search,form});responses.push(r);
  assert.equal(r.session_retains_password,false);assert.equal(r.state.invoices,0);assert.equal(r.state.jobs,0);assert.equal(r.state.services,pilot === 'inbox-correction' ? 3 : 1);
  if(r.headers.Location){
   assert.ok([302,303].includes(r.status));const destination=new URL(r.headers.Location,url);assert.equal(destination.origin,origin);
   // Chromium bypasses route interception after a fulfilled HTTP redirect.
   // Preserve the real controller result above; refresh starts an intercepted
   // native navigation, as in the existing Forms/Workspace browser fixtures.
   return route.fulfill({status:200,headers:{'Content-Type':'text/html; charset=utf-8',refresh:`0; url=${destination.href}`},body:''});
  }
  return route.fulfill({status:r.status,headers:{'Content-Type':'text/html; charset=utf-8',...r.headers},body:r.body});
 });
 const page=await bounded(context.newPage(),'page creation');page.setDefaultTimeout(5000);page.setDefaultNavigationTimeout(5000);const errors=[];page.on('pageerror',e=>errors.push(e.message));t.after(()=>assert.deepEqual(errors,[]));
 return {page,fixture,requests,responses};
}
async function register(page,email='new@example.invalid') {
 await page.getByLabel('Business name',{exact:true}).fill('Synthetic Business');
 await page.getByLabel('Full name',{exact:true}).fill('Synthetic Owner');
 await page.getByLabel('Email',{exact:true}).fill(email);
 await page.getByLabel('Password',{exact:true}).fill('SYNTHETIC-FUNNEL-PASSWORD');
 await page.getByRole('button',{name:'Create account',exact:true}).click();
}
const noOverflow=async page=>{
 const result=await page.evaluate(()=>({fits:document.documentElement.scrollWidth<=innerWidth,widths:[document.documentElement.scrollWidth,innerWidth],offenders:[...document.querySelectorAll('body *')].filter(el=>{const r=el.getBoundingClientRect();return r.width&&r.right>innerWidth+.01 || el.scrollWidth>el.clientWidth+1; }).map(el=>({tag:el.tagName,class:el.className,right:el.getBoundingClientRect().right})).slice(0,12)}));
 assert.equal(result.fits,true,'No horizontal overflow: '+JSON.stringify(result));
};
test('registration limits valid submissions across signed-out sessions without blocking a different fixture network', async t => {
 const {page,fixture,responses}=await environment(t,{width:320,javascript:false,pilot:'registration-admission'});
 const form={_csrf:'synthetic-signup-csrf',company_name:'Synthetic Business',full_name:'Synthetic Owner',
  email:'invalid-name@example.invalid',password:'SYNTHETIC-FUNNEL-PASSWORD'};
 // Invalid input cannot consume the admission budget or create accounts.
 const invalid=await fixture({method:'POST',path:'/register',form:{...form,full_name:'Owner <script>bad</script>'}});
 assert.equal(invalid.state.users,1);assert.equal(invalid.state.customers,1);
 for(const [index,email] of ['first@example.invalid','second@example.invalid'].entries()){
  await fixture({control:'reset-registration-session'});
  await page.goto(origin+'/register');await register(page,email);
  await page.waitForURL(origin+'/catalog');
  assert.equal(responses.at(-1).state.users,index+2);
  assert.equal(responses.at(-1).state.customers,index+2);
 }
 await fixture({control:'reset-registration-session'});
 await page.goto(origin+'/register');await register(page,'third@example.invalid');
 await page.getByText(/Too many registration attempts/).waitFor();
 assert.equal(responses.at(-1).state.users,3);
 assert.equal(responses.at(-1).state.customers,3);
 assert.equal(responses.at(-1).state.jobs,0);
 assert.equal(await page.getByLabel('Email',{exact:true}).inputValue(),'third@example.invalid');
 assert.equal(await page.getByLabel('Password',{exact:true}).inputValue(),'');
 await noOverflow(page);
 await fixture({control:'reset-registration-session'});
 const allowed=await fixture({method:'POST',path:'/register',peer:'second',form:{...form,email:'another@example.invalid'}});
 assert.match(allowed.headers.Location,/^\/catalog/);
 assert.equal(allowed.state.users,4);assert.equal(allowed.state.customers,4);assert.equal(allowed.session_retains_password,false);
});
registerPublicDesignCases({ environment, origin, register, noOverflow });
registerDesignReviewCases({ test, environment, origin, register, noOverflow });
registerPlanGuideCases({ environment, origin, register });
registerPublicLearningCases({ environment, origin, noOverflow });

async function contrast(page, action = '.site-home-button') {
 const ratios=await page.evaluate(selector=>{
  const luminance=color=>{const values=color.match(/[\d.]+/g).slice(0,3).map(Number).map(n=>n/255).map(n=>n<=.04045?n/12.92:((n+.055)/1.055)**2.4);return values[0]*.2126+values[1]*.7152+values[2]*.0722;};
  const ratio=(a,b)=>{const values=[luminance(a),luminance(b)].sort((a,b)=>b-a);return (values[0]+.05)/(values[1]+.05);};
  const button = getComputedStyle(document.querySelector(selector));
  const results = [ratio(button.color, button.backgroundColor)];
  if (selector === '.site-home-button') {
   const lead = getComputedStyle(document.querySelector('.site-home-lead'));
   const home = getComputedStyle(document.querySelector('.site-home'));
   results.push(ratio(lead.color, home.backgroundColor));
  }
  return results;
 }, action);
 for(const ratio of ratios)assert.ok(ratio>=4.5,'Normal-size action and paragraph contrast >= 4.5:1');
}
for(const width of [390,768,1440])for(const theme of ['light','dark'])test(`home through signup to chosen plan at ${width}px ${theme}`,async t=>{
 const {page,responses,requests}=await environment(t,{width,theme});await page.goto(origin);
 assert.equal(await page.getByRole('heading',{level:1}).count(),1);await noOverflow(page);await contrast(page);
 const hero=page.locator('.site-home-scene');
 await hero.waitFor();
 assert.equal(await hero.getAttribute('alt'),'');
 await page.waitForFunction(()=>document.querySelector('.site-home-scene')?.naturalWidth>0);
 assert.match(await hero.evaluate(el=>el.currentSrc),/sitecritter-breakthrough-red-v1-(?:512|1024|1536)\.webp$/);
 assert.equal(await page.locator('.site-home-plan').count(),2);
 assert.equal(await page.getByText('Included vertical slice',{exact:true}).count(),0);
 if(process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR){mkdirSync(process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR,{recursive:true});await page.screenshot({path:resolve(process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR,`home-${width}-${theme}.png`),fullPage:true});}
 await page.getByRole('link',{name:'Explore website plans'}).click();await page.getByRole('link',{name:'Choose Starter',exact:true}).click();
 await page.waitForURL(origin+'/register?plan=22');assert.equal(await page.locator('.site-auth-plan').textContent().then(s=>s.includes('$12.00')),true);
 assert.equal(await page.locator('[name=plan]').inputValue(),'22');await noOverflow(page);
 const accountScene=page.locator('.site-auth-story img');
 assert.equal(await accountScene.isVisible(),width>=1024);
 if(width>=1024){await accountScene.evaluate(img=>img.decode());assert.equal(await accountScene.evaluate(img=>img.naturalWidth>=512),true);}
 if(process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR)await page.screenshot({path:resolve(process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR,`register-${width}-${theme}.png`),fullPage:true});
 await register(page);await page.waitForURL(origin+'/catalog?plan=22#plan-22');
 assert.equal(await page.locator('[data-signup-choice]').getAttribute('id'),'plan-22');assert.equal(await page.locator('#plan-22 [name=plan_id]').inputValue(),'22');
 const chosen=page.locator('#plan-22');
 assert.match(await chosen.locator('.site-catalog-order-impact').innerText(),/generates an invoice for this plan.*No payment is taken now.*setup starts after payment is confirmed/s);
 assert.equal(await chosen.getByRole('button',{name:'Create order'}).getAttribute('aria-describedby'),'plan-22-order-help');
 const billing=chosen.locator('#plan-22-order-help');
 assert.match(await billing.innerText(),/Your full month starts when Builder is ready to edit\. You decide when to publish\./);
 assert.match(await billing.innerText(),/Under \$0\.50 is free and never carries over.*At \$0\.50 or more/s);
 assert.equal(await billing.getByRole('listitem').count(),3);
 const catalogGuide=page.locator('.site-catalog-guide');
 await catalogGuide.evaluate(img=>img.decode());
 assert.equal(await catalogGuide.evaluate(img=>img.naturalWidth>=1024),true);
 if(process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR)await page.screenshot({path:resolve(process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR,`catalog-${width}-${theme}.png`),fullPage:true});
 assert.equal(responses.at(-1).state.users,2);assert.equal(requests.filter(r=>r.method==='POST').length,1);await noOverflow(page);

});

for (const [width, theme, javascript] of [[320,'dark',false],[390,'light',true],[768,'dark',true],[1440,'light',false]]) {
 test('Homepage field notes and FAQ lead to real account recovery at '+width+'px',async t=>{
  const {page,fixture,requests}=await environment(t,{width,theme,javascript,pilot:'no-runtime'});
  await fixture({control:'website-inventory'});
  await page.goto(origin);
  if(width===320){
   await page.evaluate(()=>document.documentElement.style.setProperty('font-size','200%','important'));
   assert.equal(await page.evaluate(()=>getComputedStyle(document.documentElement).fontSize),'32px');
  }
  const nav=page.getByRole('navigation',{name:'Learn about SiteCritter'});
  await nav.getByRole('link',{name:'Blog & tutorials'}).press('Enter');
  await page.waitForURL(origin+'/#field-notes');
  const notes=page.getByRole('region',{name:'Small changes for a better website.'});
  assert.equal(await notes.getByRole('article').count(),3);
  assert.equal(await notes.locator('summary').count(),3);
  for(const control of await notes.locator('summary').all()){
   assert.ok(await control.evaluate(el=>el.getBoundingClientRect().height>=44));
   await control.press('Enter');
   assert.equal(await control.locator('..').getByRole('listitem').count(),3);
   assert.ok(await control.evaluate(el=>el===document.activeElement));
   await noOverflow(page);
   await control.press('Space');
   assert.equal(await control.locator('..').getByRole('listitem').count(),0);
  }
  await nav.getByRole('link',{name:'FAQ'}).press('Enter');
  await page.waitForURL(origin+'/#home-faq');
  const faq=page.getByRole('region',{name:'Before you get started.'});
  for(const control of await faq.locator('summary').all())await control.press('Enter');
  assert.match(await faq.innerText(),/does not place an order/);
  assert.match(await faq.innerText(),/no website plans available for public signup/);
  assert.equal(await page.locator('.site-home a[href*="plan="],.site-home a[href="#page-designs"]').count(),0);
  await noOverflow(page);
  await faq.getByRole('link',{name:'Recover account access'}).press('Enter');
  await page.waitForURL(origin+'/forgot-password');
  assert.ok(await page.locator('#recovery-heading').isVisible());
  assert.equal(requests.filter(request=>request.method==='POST').length,0);
 });
}

test('desktop sign-in keeps its form first in keyboard order beside the optional scene',async t=>{
 const {page}=await environment(t,{width:1440,theme:'dark',javascript:false});
 await page.goto(origin+'/login');await noOverflow(page);
 const scene=page.locator('.site-auth-story img');await scene.evaluate(img=>img.decode());
 assert.equal(await scene.isVisible(),true);
 assert.equal(await scene.evaluate(img=>img.naturalWidth>=512),true);
 await page.getByLabel('Email',{exact:true}).focus();
 assert.equal(await page.evaluate(()=>document.activeElement?.id),'login-email');
 await page.keyboard.press('Tab');
 assert.equal(await page.evaluate(()=>document.activeElement?.id),'login-password');
});

for(const width of [320,768,1024])test(`account entry reflows without overflow at ${width}px`,async t=>{
 const {page}=await environment(t,{width,theme:'dark'});
 await page.goto(origin+'/register');await noOverflow(page);
 const scene=page.locator('.site-auth-story img');
 assert.equal(await scene.isVisible(),width>=1024);
 if(width>=1024){await scene.evaluate(img=>img.decode());assert.equal(await scene.evaluate(img=>img.naturalWidth>=512),true);}
 assert.equal(await page.getByRole('button',{name:'Create account',exact:true}).isVisible(),true);
});

for(const entry of ['header','inline'])test(`${entry} existing-customer sign-in and wrong-password retry retain plan without another account or automatic order`,async t=>{
 const {page,responses}=await environment(t);await page.goto(origin+'/register?plan=23');
 assert.equal(await page.locator('nav a[href^="/register"]').getAttribute('href'),'/register?plan=23');
 const links=page.getByRole('link',{name:'Sign in',exact:true});await (entry==='header'?links.first():links.last()).click();
 await page.waitForURL(origin+'/login?plan=23');await page.getByLabel('Email',{exact:true}).fill('existing@example.invalid');await page.getByLabel('Password',{exact:true}).fill('wrong');await page.getByRole('button',{name:'Sign in',exact:true}).click();
 await page.getByRole('alert').filter({hasText:'Invalid email or password.'}).waitFor();assert.equal(await page.locator('[name=plan]').inputValue(),'23');assert.equal(await page.getByLabel('Password',{exact:true}).inputValue(),'');
 await page.getByLabel('Password',{exact:true}).fill('SYNTHETIC-FUNNEL-PASSWORD');await page.getByRole('button',{name:'Sign in',exact:true}).click();await page.waitForURL(origin+'/catalog?plan=23#plan-23');
 assert.equal(responses.at(-1).state.users,1);assert.equal(await page.locator('[data-signup-choice]').getAttribute('id'),'plan-23');
});

test('native password limits and duplicate registration keep choice and escaped identity while clearing the password',async t=>{
 const {page,requests,responses}=await environment(t);await page.goto(origin+'/register?plan=22');
 await page.getByLabel('Business name',{exact:true}).fill('Synthetic Business');await page.getByLabel('Full name',{exact:true}).fill('<script>Draft Owner</script>');await page.getByLabel('Email',{exact:true}).fill('existing@example.invalid');await page.getByLabel('Password',{exact:true}).fill('short');await page.getByRole('button',{name:'Create account',exact:true}).click();assert.equal(requests.filter(r=>r.method==='POST').length,0);
 const password=page.getByLabel('Password',{exact:true}),owner=page.getByLabel('Full name',{exact:true});
 for(const [value,notice] of [
  ['<script>Draft Owner</script>','Use plain text for both names'],
  ['Draft Owner & Co.','An account with that email already exists.'],
 ]){
  await owner.fill(value);
  await password.fill('SYNTHETIC-FUNNEL-PASSWORD');
  await page.getByRole('button',{name:'Create account',exact:true}).click();
  await page.getByRole('alert').filter({hasText:notice}).waitFor();
  assert.equal(await page.locator('[name=plan]').inputValue(),'22');
  assert.equal(await owner.inputValue(),value);
  assert.equal(await password.inputValue(),'');
  assert.equal(responses.at(-1).state.users,1);
  assert.equal(responses.at(-1).session_retains_password,false);
  assert.doesNotMatch(responses.at(-1).body,/<script>Draft Owner<\/script>/);
 }
});
for(const control of ['price','remove-plan'])test(`catalog revalidates ${control} during signup`,async t=>{
 const {page,fixture}=await environment(t);await page.goto(origin+'/register?plan=22');await fixture({control});await register(page);await page.waitForURL(origin+'/catalog?plan=22#plan-22');
 if(control==='price'){assert.equal(await page.locator('#plan-22').textContent().then(s=>s.includes('$19.25')),true);assert.equal(await page.locator('#plan-22').textContent().then(s=>s.includes('$12.00')),false);}
 else {await page.getByText('Your earlier plan choice is no longer available.',{exact:false}).waitFor();assert.equal(await page.locator('[data-signup-choice]').count(),0);assert.equal(await page.locator('#plan-22').count(),0);}
});

test('native no-JavaScript signup carries plan and current catalog without a client-side cart',async t=>{
 const {page}=await environment(t,{javascript:false,theme:'dark'});await page.goto(origin);await noOverflow(page);await page.getByRole('link',{name:'Choose Starter',exact:true}).click();await register(page);await page.waitForURL(origin+'/catalog?plan=22#plan-22');assert.equal(await page.locator('[data-signup-choice]').getAttribute('id'),'plan-22');
});

for(const input of ['plan=22%2F%2Fevil.example','plan=001','plan%5Bx%5D=22','plan=-1','return_to=https%3A%2F%2Fevil.example'])test(`untrusted signup navigation ${input} cannot set a plan or redirect destination`,async t=>{
 const {page}=await environment(t);await page.goto(origin+'/register?'+input);assert.equal(await page.locator('[name=plan]').count(),0);await register(page);await page.waitForURL(origin+'/catalog');assert.equal(await page.locator('[data-signup-choice]').count(),0);
});

test('inactive and non-website choices disclose unavailability without selecting an add-on or retired plan',async t=>{
 const {page}=await environment(t);
 for(const id of [24,25,26,27,999]){await page.goto(origin+'/register?plan='+id);await page.getByText('That plan can’t be confirmed right now.',{exact:false}).waitFor();assert.equal(await page.locator('.site-auth-plan-name').count(),0);}
});

test('narrow large-text home escapes long plan names and retains keyboard targets',async t=>{
 const {page,fixture}=await environment(t,{width:320});await fixture({control:'long-name'});await page.goto(origin);await page.addStyleTag({content:'html { font-size: 200%; }'});await noOverflow(page);assert.equal(await page.evaluate(()=>!!window.badPlan),false);
 const link=page.locator('.site-home-plan a').first();await link.focus();assert.equal(await link.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');assert.ok((await link.boundingBox()).height>=44);
});

test('a signed-in customer proceeds to plan review and a stale signup tab cannot create another identity',async t=>{
 const {page,fixture}=await environment(t);await page.goto(origin+'/register?plan=22');await register(page);await page.waitForURL(origin+'/catalog?plan=22#plan-22');
 await page.goto(origin+'/register?plan=23');await page.waitForURL(origin+'/catalog?plan=23#plan-23');
 const result=await fixture({method:'POST',path:'/register',form:{_csrf:'synthetic-signup-csrf',plan:'22',company_name:'Stale Business',full_name:'Stale Owner',email:'stale@example.invalid',password:'SYNTHETIC-FUNNEL-PASSWORD'}});
 assert.equal(result.headers.Location,'/catalog?plan=22#plan-22');assert.equal(result.state.users,2);assert.equal(result.state.customers,2);assert.equal(result.state.invoices,0);assert.equal(result.state.jobs,0);assert.equal(result.session_retains_password,false);
});

test('expired CSRF returns to the chosen-plan signup without creating an account or retaining a password',async t=>{
 const {page,responses}=await environment(t);await page.goto(origin+'/register?plan=22');await page.locator('[name=_csrf]').evaluate(el=>el.value='expired');await register(page);
 await page.getByRole('alert').filter({hasText:'Your session expired.'}).waitFor();assert.equal(await page.locator('[name=plan]').inputValue(),'22');assert.equal(await page.getByLabel('Password',{exact:true}).inputValue(),'');assert.equal(responses.at(-1).state.users,1);
});

test('approved raw hosting explains invoice and setup without Builder or public signup exposure',async t=>{
 const {page,fixture,requests}=await environment(t,{width:320,theme:'dark',javascript:false});
 await page.goto(origin);assert.equal(await page.getByText('Raw web hosting',{exact:true}).count(),0);
 await page.goto(origin+'/register?plan=28');
 assert.equal(await page.getByText('Raw web hosting',{exact:true}).count(),0);
 await register(page);
 await page.waitForURL(origin+'/catalog?plan=28#plan-28');
 assert.equal(await page.getByText('Raw web hosting',{exact:true}).count(),0);
 assert.equal(await page.getByText(/earlier plan choice is no longer available/).isVisible(),true);
 await fixture({control:'approve-raw'});
 await page.reload();
 const card=page.locator('#plan-28');
 assert.equal(await card.getByRole('heading',{name:'Raw web hosting'}).isVisible(),true);
 assert.match(await card.innerText(),/Private hosting pilot/);
 assert.match(await card.innerText(),/without converting it to Builder/);
 assert.match(await card.innerText(),/platform owner manages your approved custom site/);
 assert.match(await card.innerText(),/Creating the invoice does not charge you or make your site public/);
 assert.match(await card.innerText(),/Verified payment queues setup/);
 const order=card.getByRole('button',{name:'Create raw hosting invoice',exact:true});
 assert.equal(await order.getAttribute('aria-describedby'),'plan-28-order-help');
 const terms=card.locator('#plan-28-order-help');
 assert.ok(await terms.isVisible());
 assert.equal(await terms.getByRole('listitem').count(),3);
 assert.match(await terms.innerText(),/Pay \$12\.50 up front.*starts when we verify your site is usable.*last day/s);
 assert.match(await terms.innerText(),/UTC.*round once to cents.*Under \$0\.50 is free and never carries over.*At \$0\.50 or more.*exact prorated amount/s);
 assert.match(await terms.innerText(),/\$12\.50 is due on the first of each month/);
 assert.equal(await card.getByText('Partial month.',{exact:true}).count(),1);
 assert.equal(await page.locator('#plan-22').getByText('Partial month.',{exact:true}).count(),1);
 assert.equal(await page.locator('#plan-24').getByText('Partial month.',{exact:true}).count(),0);
 await order.focus();
 assert.ok(await order.evaluate(el=>el===document.activeElement));
 assert.equal(await order.evaluate(el=>el.form.getAttribute('action')),'/orders');
 assert.equal(await card.locator('[name=plan_id]').inputValue(),'28');
 await noOverflow(page);
 await fixture({control:'revoke-raw'});
 await page.reload();
 assert.equal(await card.count(),0);
 assert.ok(!requests.some(r=>r.method==='POST'&&r.path==='/orders'));
});

test('an approved account cannot order the pilot while payment confirmation is unconfigured',async t=>{
 const {page,fixture,requests}=await environment(t,{width:390,javascript:false,pilot:'missing-webhook'});
 await page.goto(origin+'/register?plan=28');await register(page);
 await page.waitForURL(origin+'/catalog?plan=28#plan-28');
 await fixture({control:'approve-raw'});await page.reload();
 assert.equal(await page.locator('#plan-28').count(),0);
 assert.equal(await page.getByRole('button',{name:'Create raw hosting invoice'}).count(),0);
 assert.equal(await page.locator('#plan-22').isVisible(),true);
 assert.doesNotMatch(await page.content(),/sk_live_|whsec_/);
 assert.ok(!requests.some(r=>r.method==='POST'&&r.path==='/orders'));
 await noOverflow(page);
});

for (const [width, javascript] of [[320, false], [1440, true]]) {
    for (const [pilot, removed] of [
        ['builder-only', false], ['builder-only', true], ['no-runtime', false],
        ['full-runtime', false], ['full-runtime', true],
    ]) {
        test(`Ordinary hosting held from discovery through catalog at ${width}px, ${pilot}, retired plan ${removed}`, async t => {
            const available = pilot !== 'no-runtime' && !removed;
            const {page, fixture, requests, responses} = await environment(t, {width, javascript, pilot});
            await fixture({control: 'website-inventory'});
            // The no-runtime case keeps both plans active. Neither can be ordered.
            if (removed) await fixture({control: 'remove-plan'});
            await page.goto(origin);
            const home = page.locator('.site-home');
            assert.doesNotMatch(await home.innerText(), /Bring a|Your own site|Business email|domain registration/i);
            assert.equal(await home.locator('.home-plan-intent,[data-mail-offer],a[href*="plan=23"]').count(), 0);
            assert.equal(await home.locator('.site-home-plan').count(), available ? 1 : 0);
            await noOverflow(page);
            if (available) {
                assert.match(await home.locator('h1').innerText(), /Block by block/);
                assert.match(await home.locator('.site-home-start').innerText(), /start with a template or a blank page/);
                assert.match(await home.locator('.site-home-start').innerText(), /first paid month starts when your workspace is ready/);
                await home.getByText('Do I need to manage a server?', {exact: true}).press('Enter');
                const hosting = home.locator('details').filter({hasText: 'Do I need to manage a server?'});
                assert.match(await hosting.innerText(), /manages the website files and database/);
                assert.match(await hosting.innerText(), /separate approval and is managed by the platform owner/);
                await noOverflow(page);
                await home.getByRole('link', {name: 'Explore website plans'}).press('Enter');
                await home.getByRole('link', {name: 'Choose Starter'}).press('Enter');
                await page.waitForURL(origin + '/register?plan=22');
                assert.match(await page.locator('.site-auth-plan').innerText(), /Builder included/);
            } else {
                assert.equal(await home.locator('a[href="#website-plans"],a[href="#page-designs"],.site-home-start').count(), 0);
                await home.locator('.site-home-empty a').press('Enter');
                await page.waitForURL(origin + '/register');
                assert.equal(await page.locator('[name=plan]').count(), 0);
            }
            await noOverflow(page);
            assert.doesNotMatch(await page.locator('main').innerText(), /Your own site|Bring a site/);
            await register(page);
            await page.waitForURL(origin + '/catalog' + (available ? '?plan=22#plan-22' : ''));
            await noOverflow(page);
            assert.equal(await page.locator('[data-signup-choice]').count(), available ? 1 : 0);
            assert.equal(await page.locator('form[action="/orders"]').count(), available ? 1 : 0);
            assert.doesNotMatch(await page.locator('main').innerText(), /free websites|Domain and HTTPS management/i);
            await page.getByText('Account created.', {exact: false}).waitFor();
            if (!available) {
                await page.getByText('No plans are available', {exact: false}).waitFor();
                assert.doesNotMatch(await page.locator('body').innerText(), /Explore plans for your website/i);
            }
            assert.deepEqual(requests.filter(r => r.method === 'POST').map(r => r.path), ['/register']);
            assert.equal(responses.at(-1).state.users, 2);
            await page.goto(origin + '/catalog?plan=23');
            assert.equal(await page.locator('#plan-23,[data-signup-choice]').count(), 0);
            assert.match(await page.locator('main').innerText(), /earlier plan choice is no longer available/);
        });
    }
}

for (const javascript of [true, false]) {
    test(`A failed plan read can be retried without losing the selection at 320px, JS ${javascript}`, async t => {
        const {page, fixture, requests} = await environment(t, {
            width: 320, javascript, theme: javascript ? 'light' : 'dark',
        });
        await page.goto(origin + '/register?plan=22');
        await register(page);
        await page.waitForURL(origin + '/catalog?plan=22#plan-22');
        await page.locator('[data-signup-choice]').waitFor();

        await fixture({control: 'interrupt-catalog'});
        const failed = await page.reload();
        assert.equal(failed.status(), 503);
        assert.equal(failed.headers()['cache-control'], 'private, no-store');
        await page.getByRole('heading', {name: 'We couldn’t load plans'}).waitFor();
        assert.equal(await page.locator('.site-catalog form').count(), 0);
        assert.doesNotMatch(await page.locator('body').innerText(), /no longer available|SQLSTATE|PDOException/);
        assert.equal(await page.getByRole('link', {name: /Back to dashboard/}).getAttribute('href'), '/dashboard');
        await noOverflow(page);

        const retry = page.getByRole('link', {name: 'Try again', exact: true});
        await contrast(page, '.site-catalog-heading .btn-primary');
        await retry.hover();
        await contrast(page, '.site-catalog-heading .btn-primary');
        await fixture({control: 'restore-catalog'});
        await retry.focus();
        await retry.press('Enter');
        await page.locator('[data-signup-choice]').waitFor();
        assert.equal(new URL(page.url()).search, '?plan=22');
        assert.equal(await page.locator('[data-signup-choice]').getAttribute('id'), 'plan-22');
        assert.deepEqual(requests.filter(r => r.method === 'POST').map(r => r.path), ['/register']);
        await noOverflow(page);
    });
}

test('an empty website catalog offers account setup without advertising email as standalone hosting',async t=>{
 const {page,fixture}=await environment(t);await fixture({control:'remove-all-plans'});await page.goto(origin);await page.getByRole('heading',{name:'Website plans aren’t available right now.'}).waitFor();assert.equal(await page.locator('.site-home-plan').count(),0);assert.equal(await page.locator('.site-home-empty a').getAttribute('href'),'/register');await noOverflow(page);
});

for (const javascript of [true,false]) test(`business-email price guidance at 390px with JavaScript ${javascript}`,async t=>{
 const {page,requests}=await environment(t,{javascript});await page.goto(origin+'/login');
 await page.getByLabel('Email',{exact:true}).fill('existing@example.invalid');
 await page.getByLabel('Password',{exact:true}).fill('SYNTHETIC-FUNNEL-PASSWORD');
 await page.getByRole('button',{name:'Sign in',exact:true}).click();
 await page.waitForURL(origin+'/dashboard');
 await page.goto(origin+'/catalog');
 const email=page.locator('#plan-24'), quantity=email.getByRole('spinbutton',{name:'Number of inboxes'});
 const total=email.locator('[data-inbox-monthly-estimate]');
 assert.match(await email.textContent(),/price per inbox times the number you choose/);
 if(javascript) {
  await email.getByText('Estimated monthly total: $4.17',{exact:true}).waitFor();
  await quantity.press('ArrowUp');
  await email.getByText('Estimated monthly total: $8.34',{exact:true}).waitFor();
  await quantity.fill('7');
  assert.equal(await total.textContent(),'Estimated monthly total: $29.19');
  for(const bad of ['0','1.5','1e1','11','']) {
   await quantity.fill(bad);
   assert.equal(await total.textContent(),'');
  }
  await quantity.fill('10');assert.equal(await total.textContent(),'Estimated monthly total: $41.70');
 } else {
  assert.equal(await total.isVisible(),false);
  await quantity.fill('7');assert.equal(await quantity.inputValue(),'7');
 }
 assert.deepEqual(requests.filter(r=>r.method==='POST').map(r=>r.path),['/login']);
 await noOverflow(page);
});

for (const javascript of [true, false]) {
    test(`Business email preserves the reviewed website through a quantity correction with JavaScript ${javascript}`, async t => {
        const {page} = await environment(t, {width: 320, javascript});
        await page.goto(origin + '/login?plan=24');
        await page.getByLabel('Email', {exact: true}).fill('existing@example.invalid');
        await page.getByLabel('Password', {exact: true}).fill('SYNTHETIC-FUNNEL-PASSWORD');
        await page.getByRole('button', {name: 'Sign in', exact: true}).click();
        await page.waitForURL(origin + '/catalog?plan=24#plan-24');

        const card = page.locator('#plan-24');
        const quantity = card.getByRole('spinbutton', {name: 'Number of inboxes'});
        const create = card.getByRole('button', {name: /Create order/});
        const rule = card.locator('[data-inbox-rule]');
        const estimate = card.locator('[data-inbox-monthly-estimate]');
        const fields = () => card.locator('form').evaluate(form => [...new FormData(form)]);
        const reviewed = new Map(await fields());
        assert.equal(reviewed.get('parent_service_id'), '701');
        assert.match(reviewed.get('purchase_request_key'), /^[a-f0-9]{32}$/);
        const orders = [];
        await page.route(origin + '/orders', route => {
            const request = route.request();
            orders.push({method: request.method(), fields: [...new URLSearchParams(request.postData())]});
            return route.fulfill({contentType: 'text/html', body: '<title>Order submission captured</title>'});
        });

        // Native min/max/step constraints work without scripts. Some browsers
        // also consider 1e1, 01 and 1.0 integers even though billing rejects them.
        for (const invalid of javascript ? ['11', '1.5', '01', '1e1', '1.0', ''] : ['11', '1.5', '']) {
            await quantity.fill(invalid);
            assert.equal(await quantity.evaluate(input => input.validity.valid), false);
            assert.equal(await rule.isVisible(), true);
            assert.match(await rule.innerText(), /from 1 to 10.*no leading zeros/);
            assert.equal(await estimate.isVisible(), false);
            if (javascript) assert.equal(await quantity.getAttribute('aria-invalid'), 'true');
        }
        await quantity.fill(javascript ? '01' : '11');
        await create.press('Enter');
        assert.equal(await quantity.evaluate(input => input === document.activeElement), true);
        assert.deepEqual(orders, []);
        await noOverflow(page);

        await quantity.fill('7');
        assert.equal(await quantity.evaluate(input => input.validity.valid), true);
        assert.equal(await quantity.getAttribute('aria-invalid'), null);
        assert.equal(await rule.isVisible(), !javascript);
        if (javascript) assert.equal(await estimate.innerText(), 'Estimated monthly total: $29.19');
        reviewed.set('inbox_quantity', '7');
        assert.deepEqual(await fields(), [...reviewed]);
        await Promise.all([page.waitForResponse(origin + '/orders'), create.press('Enter')]);
        assert.deepEqual(orders, [{method: 'POST', fields: [...reviewed]}]);
    });
}

test('Business email preserves the selected website after a native server rejection', async t => {
    const {page, requests, responses} = await environment(t, {width: 320, javascript: false, pilot: 'inbox-correction'});
    await page.goto(origin + '/login');
    await page.getByLabel('Email', {exact: true}).fill('existing@example.invalid');
    await page.getByLabel('Password', {exact: true}).fill('SYNTHETIC-FUNNEL-PASSWORD');
    await page.getByRole('button', {name: 'Sign in', exact: true}).click();
    await page.waitForURL(origin + '/dashboard');
    await page.goto(origin + '/catalog');
    const card = page.locator('#plan-24');
    const quantity = card.getByRole('spinbutton', {name: 'Number of inboxes'});
    const website = card.locator('select[name=parent_service_id]');
    const submit = card.getByRole('button', {name: /Create order/});
    await website.selectOption('702');
    // The browser accepts this numeric value. Billing requires canonical digits.
    await quantity.fill('01');
    assert.equal(await quantity.evaluate(el => el.validity.valid), true);
    const posted = requests.length;
    await submit.press('Enter');
    const destination = '/catalog?website=702&edit_inboxes=24#plan-24-inboxes';
    await page.waitForURL(origin + destination);
    assert.equal(requests[posted].path, '/orders');
    assert.equal(requests[posted].form.inbox_quantity, '01');
    assert.equal(responses[posted].status, 303);
    assert.equal(responses[posted].headers.Location, destination);
    assert.match(await page.locator('body').innerText(), /Choose a valid number of inboxes/);
    assert.match(await card.locator('[data-inbox-rule]').innerText(), /enter the inbox count again/);
    assert.equal(await website.inputValue(), '702');
    assert.equal(await quantity.inputValue(), '');
    assert.equal(await quantity.evaluate(el => el.validity.valueMissing), true);
    await submit.press('Enter');
    assert.equal(await quantity.evaluate(el => document.activeElement === el), true);
    await quantity.press('7');
    assert.equal(await quantity.inputValue(), '7');
    assert.equal(await quantity.evaluate(el => el.form.checkValidity()), true);
    assert.equal(await website.inputValue(), '702');
    await noOverflow(page);
    await page.goto(origin + '/catalog?website=703&edit_inboxes=24');
    assert.equal(await website.inputValue(), '');
    assert.doesNotMatch(await card.textContent(), /Other workspace/);
    assert.deepEqual(requests.filter(r => r.method === 'POST').map(r => r.path), ['/login', '/orders']);
});

test('approved free website guidance requires an eligible catalog row', async t => {
 const {page,fixture}=await environment(t,{width:320,javascript:false});
 await fixture({control:'approval-plan'});
 await page.goto(origin+'/register?plan=22');await register(page);
 await page.waitForURL(origin+'/catalog?plan=22#plan-22');
 const note=page.getByRole('complementary',{name:'Before you order'});
 assert.match(await note.innerText(),/Approved free websites do not create an invoice/);
 await noOverflow(page);
});

test('plan categories go to the intended plan, with order and payment explained before any action',async t=>{
 const {page,requests}=await environment(t,{width:320,theme:'dark',javascript:false});
 await page.goto(origin+'/register?plan=22');await register(page);await page.waitForURL(origin+'/catalog?plan=22#plan-22');
 const note=page.getByRole('complementary',{name:'Before you order'});
 assert.match(await note.innerText(),/Ordering a paid plan creates an invoice\. Setup starts after payment/);
 assert.doesNotMatch(await note.innerText(),/free websites/i);
 const categories=page.getByRole('navigation',{name:'Plan categories',exact:true});
 assert.deepEqual(await page.locator('.site-catalog-group h2').allTextContents(),['Website hosting','Business email','Domains']);
 assert.deepEqual(await page.locator('.site-catalog-group .site-catalog-plan').count(),4);
 assert.equal(await page.getByRole('region',{name:'Website hosting'}).locator('.site-catalog-plan').count(),2);
 for(const [name,id] of [['Website hosting',22],['Business email',24],['Domains',25]]){
  const link=categories.getByRole('link',{name,exact:true});
  assert.ok((await link.boundingBox()).height>=44);
  await link.press('Enter');
  await page.waitForURL(url=>url.hash==='#plan-'+id);
  assert.equal(await page.locator('#plan-'+id).evaluate(el=>el===document.activeElement),true);
 }
 assert.match(await page.locator('#plan-25').innerText(),/\$15\.00\s*\/ year/);
 const email=page.locator('#plan-24');
 assert.match(await email.locator('.site-catalog-order-impact').innerText(),/invoice for the number of inboxes you choose.*No payment is taken now.*setup starts after payment is confirmed/s);
 assert.equal(await email.getByRole('button',{name:'Create order'}).getAttribute('aria-describedby'),'plan-24-order-help');
 await page.locator('html').evaluate(el=>el.style.fontSize='200%');
 await noOverflow(page);
 assert.ok(!requests.some(x=>x.method==='POST' && /\/orders|\/billing/.test(x.url??x.path??'')));
});

test('website plan Back returns to Dashboard only for its literal origin without JavaScript',async t=>{
 const {page}=await environment(t,{width:320,javascript:false});
 await page.goto(origin+'/register?plan=22');await register(page);
 await page.waitForURL(origin+'/catalog?plan=22#plan-22');
 await page.goto(origin+'/catalog?category=websites&from=dashboard');
 assert.deepEqual(await page.locator('.site-catalog-group h2').allTextContents(),['Website hosting']);
 const back=page.getByRole('link',{name:'Back to Dashboard websites',exact:true});
 assert.equal(await back.getAttribute('href'),'/dashboard#websites');
 await noOverflow(page);
 await back.press('Enter');await page.waitForURL(origin+'/dashboard#websites');
 for(const query of ['category=websites','category=websites&from=unknown','category=websites&from%5B%5D=dashboard']){
   await page.goto(origin+'/catalog?'+query);
   assert.equal(await page.getByRole('link',{name:'Back to Websites',exact:true}).getAttribute('href'),'/websites');
   assert.equal(await back.count(),0);
 }
 await page.goto(origin+'/catalog?from=dashboard');
 assert.equal(await back.count(),0);
 assert.deepEqual(await page.locator('.site-catalog-group h2').allTextContents(),['Website hosting','Business email','Domains']);
});

for (const [width, javascript] of [[320, false], [1200, true]]) {
    test(`Held hosting keeps a new account's directory and plan filter truthful at ${width}px`, async t => {
        const {page, requests} = await environment(t, {width, javascript, pilot: 'no-runtime'});
        await page.goto(origin + '/register');
        await register(page);
        await page.waitForURL(origin + '/catalog');
        await page.goto(origin + '/websites');
        const main = page.locator('main');
        assert.equal(await main.getByRole('link', {name: 'Review account'}).getAttribute('href'), '/account');
        assert.equal(await main.getByRole('search').count(), 0);
        assert.doesNotMatch(await main.innerText(), /Add website|Choose a hosting plan|Compare website plans/);
        await noOverflow(page);
        await main.getByRole('link', {name: 'Website plans', exact: true}).press('Enter');
        const heading = main.getByRole('heading', {name: 'Website plans', level: 1, exact: true});
        await heading.waitFor();
        await main.getByText(/No website plans are available right now/).waitFor();
        assert.equal(await page.locator('form[action="/orders"]').count(), 0);
        await page.locator('html').evaluate(el => el.style.fontSize = '200%');
        await noOverflow(page);
        assert.ok(await heading.evaluate(el => el.clientHeight <= 2 * parseFloat(getComputedStyle(el).lineHeight) + 1),
            'Website plans should fit without breaking either word at double text size');
        await page.getByRole('link', {name: 'Back to Websites'}).press('Enter');
        await page.waitForURL(origin + '/websites');
        await page.goto(origin + '/websites?q=example');
        await page.getByRole('search').waitFor();
        await page.getByRole('link', {name: 'Clear search'}).press('Enter');
        await page.getByRole('link', {name: 'Review account'}).waitFor();
        assert.deepEqual(requests.filter(r => r.method === 'POST').map(r => r.path), ['/register']);
    });
}

test('Add website opens only website plans and keeps recovery available without JavaScript', async t => {
 const {page,fixture,requests}=await environment(t,{width:320,theme:'dark',javascript:false});
 await page.goto(origin+'/register?plan=22'); await register(page);
 await page.waitForURL(origin+'/catalog?plan=22#plan-22');
 const orderForms = await page.locator('#plan-22 form').evaluateAll(forms=>forms.map(form=>[form.getAttribute('action'),form.getAttribute('method'),new FormData(form).get('plan_id')]));
 assert.ok(orderForms.length > 0);
 await page.goto(origin+'/websites');
 const add=page.getByRole('link',{name:'Add website',exact:true});
 const compare=page.getByRole('link',{name:'Compare website plans',exact:true});
 for(const link of [add,compare]) assert.equal(await link.getAttribute('href'),'/catalog?category=websites');
 await add.press('Enter'); await page.waitForURL(origin+'/catalog?category=websites');
 await page.getByRole('heading',{name:'Choose a website plan',exact:true}).waitFor();
 assert.deepEqual(await page.locator('.site-catalog-group h2').allTextContents(),['Website hosting']);
 assert.equal(await page.locator('.site-catalog-plan').count(),2);
 assert.deepEqual(await page.locator('#plan-22 form').evaluateAll(forms=>forms.map(form=>[form.getAttribute('action'),form.getAttribute('method'),new FormData(form).get('plan_id')])),orderForms);
 await noOverflow(page);
 await page.getByRole('link',{name:'Back to Websites',exact:true}).press('Enter'); await page.waitForURL(origin+'/websites');
 await fixture({control:'remove-all-plans'});
 await compare.press('Enter'); await page.waitForURL(origin+'/catalog?category=websites');
 await page.getByText('No website plans are available right now.',{exact:false}).waitFor();
 assert.equal(await page.locator('.site-catalog-plan').count(),0);
 await page.getByRole('link',{name:'View all plans',exact:true}).press('Enter'); await page.waitForURL(origin+'/catalog');
 assert.deepEqual(await page.locator('.site-catalog-group h2').allTextContents(),['Business email','Domains']);
 await page.goto(origin+'/catalog?category%5B%5D=websites');
 assert.deepEqual(await page.locator('.site-catalog-group h2').allTextContents(),['Business email','Domains']);
 assert.ok(!requests.some(r=>r.method==='POST' && r.path!=='/register'));
});

test('public setup guidance and account steps remain usable at phone width without JavaScript',async t=>{
 const {page,requests}=await environment(t,{width:320,theme:'dark',javascript:false});
 await page.goto(origin);
 const how=page.getByRole('link',{name:'See how setup works',exact:true});
 assert.ok((await how.boundingBox()).height>=44);
 await how.press('Enter');
 await page.waitForURL(origin+'/#home-start-heading');
 assert.equal(await page.locator('#home-start-heading').evaluate(el=>el===document.activeElement),true);
 await page.getByRole('link',{name:'Choose Starter',exact:true}).press('Enter');
 await page.waitForURL(origin+'/register?plan=22');
 const steps=page.getByRole('list',{name:'Account setup steps'});
 assert.match(await steps.innerText(),/Create account[\s\S]*Current step[\s\S]*Review plans[\s\S]*Next, no order yet/);
 assert.equal(await steps.locator('[aria-current=step]').count(),1);
 assert.equal(await page.getByRole('group',{name:'About you'}).getByLabel('Full name',{exact:true}).count(),1);
 assert.equal(await page.getByRole('group',{name:'Sign-in details'}).getByLabel('Password',{exact:true}).getAttribute('autocomplete'),'new-password');
 await page.locator('html').evaluate(el=>el.style.fontSize='200%');
 await noOverflow(page);
 assert.equal(requests.filter(r=>r.method==='POST').length,0);
});


test('signup explains corrections in place and keeps the first step compact', async t => {
 const {page, requests} = await environment(t);
 await page.goto(origin + '/register?plan=22');
 const company = page.getByLabel('Business name', {exact:true});
 const email = page.getByLabel('Email', {exact:true});
 const password = page.getByLabel('Password', {exact:true});
 assert.equal(await page.locator('nav a[href^="/register"]').isVisible(), false);
 assert.ok(await password.evaluate(el => el.getBoundingClientRect().bottom <= innerHeight));
 await company.fill('   ');
 await company.press('Tab');
 assert.equal(await company.getAttribute('aria-invalid'), 'true');
 await company.fill('Studio');
 assert.equal(await company.getAttribute('aria-invalid'), null);
 await email.fill('owner@invalid');
 await email.press('Tab');
 assert.equal(await email.getAttribute('aria-describedby'), 'register-email-hint');
 await page.getByText('Enter a complete email address like name@example.com.').waitFor();
 await email.fill('owner@example.invalid');
 assert.equal(await email.getAttribute('aria-describedby'), null);
 const hint = page.locator('#register-password-hint');
 await password.fill('123456789');
 assert.equal(await hint.innerText(), 'Use at least 10 characters.');
 await password.press('0');
 assert.equal(await hint.innerText(), 'Minimum length met.');
 await password.press('Backspace');
 assert.equal(await hint.innerText(), 'Use at least 10 characters.');
 assert.equal(requests.filter(request => request.method === 'POST').length, 0);
 await noOverflow(page);
});

test('invalid signup POST keeps the plan and non-secret entries without creating a customer', async t => {
 const {page, responses} = await environment(t, {width:320, javascript:false});
 await page.goto(origin + '/register?plan=22');
 await page.locator('form[action="/register"]').evaluate(form => { form.noValidate = true; });
 await register(page, 'owner@invalid');
 await page.getByRole('alert').filter({hasText:'Enter a complete email address'}).waitFor();
 assert.equal(await page.locator('[name=plan]').inputValue(), '22');
 assert.equal(await page.getByLabel('Business name').inputValue(), 'Synthetic Business');
 assert.equal(await page.getByLabel('Email', {exact:true}).inputValue(), 'owner@invalid');
 assert.equal(await page.getByLabel('Password', {exact:true}).inputValue(), '');
 const result = responses.at(-1);
 assert.equal(result.state.users, 1);
 assert.equal(result.state.customers, 1);
 assert.equal(result.session_retains_password, false);
 await noOverflow(page);
 await register(page);
 await page.waitForURL(origin + '/catalog?plan=22#plan-22');
 assert.equal(responses.at(-1).state.customers, 2);
});

test('signup and sign-in can reveal a typed password without submitting or retaining it',async t=>{
 const {page,requests}=await environment(t,{width:320,theme:'dark'});
 for(const [path,autocomplete] of [['/register','new-password'],['/login','current-password']]){
  await page.goto(origin+path+'?plan=22');
  await page.addStyleTag({content:'html { font-size: 200%; }'});
  const field=page.getByLabel('Password',{exact:true});
  assert.equal(await field.getAttribute('autocomplete'),autocomplete);
  assert.equal(await field.getAttribute('type'),'password');
  await field.fill('synthetic-visible-only-on-request');
  const show=page.getByRole('button',{name:'Show password',exact:true});
  assert.ok((await show.boundingBox()).height>=44);
  await show.press('Enter');
  assert.equal(await field.getAttribute('type'),'text');
  assert.equal(await field.inputValue(),'synthetic-visible-only-on-request');
  await page.getByRole('button',{name:'Hide password',exact:true}).press('Enter');
  assert.equal(await field.getAttribute('type'),'password');
  await show.press('Enter');
  await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pagehide')));
  assert.equal(await field.getAttribute('type'),'password');
  assert.equal(await field.inputValue(),'synthetic-visible-only-on-request');
  assert.equal(requests.filter(request=>request.method==='POST').length,0);
  assert.equal(await page.evaluate(()=>JSON.stringify(localStorage)+JSON.stringify(sessionStorage)).then(value=>value.includes('synthetic-visible-only-on-request')),false);
  await noOverflow(page);
 }
});

test('password reveal is not shown when JavaScript is unavailable',async t=>{
 const {page}=await environment(t,{width:320,javascript:false});
 for(const path of ['/register','/login']){
  await page.goto(origin+path);
  assert.equal(await page.getByRole('button',{name:'Show password',exact:true}).count(),0);
  assert.equal(await page.getByLabel('Password',{exact:true}).getAttribute('type'),'password');
  await noOverflow(page);
 }
});

test('appearance radios follow keyboard and device without submitting the login form', async t => {
 const {page}=await environment(t,{width:320});
 await page.goto(origin+'/login');
 const group=page.getByRole('radiogroup',{name:'Appearance'});
 const radio=name=>group.getByRole('radio',{name,exact:true});
 const theme=()=>page.locator('html').getAttribute('data-bs-theme');
 await radio('Light').focus();
 await page.keyboard.press('ArrowRight');
 assert.ok(await radio('System').isChecked());
 assert.equal(await theme(),'dark');
 await page.emulateMedia({colorScheme:'light'});
 await page.waitForSelector('html[data-bs-theme="light"]');
 await page.keyboard.press('ArrowRight');
 assert.ok(await radio('Dark').isChecked());
 assert.ok(await radio('Dark').evaluate(el=>el.matches(':focus-visible')));
 assert.equal(await theme(),'dark');
 assert.equal(await page.evaluate(()=>localStorage.getItem('sitecritter:appearance')),'dark');
 assert.equal(new URL(page.url()).pathname,'/login');
 assert.ok(await group.evaluate(el=>el.getBoundingClientRect().right<=innerWidth && el.scrollWidth<=el.clientWidth));
});

test('scriptless login uses the device theme without inactive appearance controls', async t => {
 const {page}=await environment(t,{width:320,javascript:false,theme:'dark'});
 await page.goto(origin+'/login');
 assert.equal(await page.getByRole('radiogroup',{name:'Appearance'}).count(),0);
 assert.ok(await page.getByRole('button',{name:'Sign in',exact:true}).isVisible());
 assert.equal(await page.locator('.site-header').evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(24, 23, 26)');
});

test('phone sign-in keeps a selected plan and makes the next action visible above the fold', async t => {
 const {page}=await environment(t,{width:390,theme:'dark'});
 await page.goto(origin+'/login?plan=23');
 assert.equal(await page.getByRole('link',{name:'Sign in',exact:true}).count(),0);
 assert.ok(await page.locator('.site-header').evaluate(el => el.getBoundingClientRect().height < 100));
 const themes = page.getByRole('radiogroup',{name:'Appearance'});
 assert.equal(await themes.getByRole('radio',{name:'Dark'}).isChecked(),true);
 assert.equal(await themes.getByRole('radio').count(),3);
 assert.ok(await themes.evaluate(group => [...group.querySelectorAll('svg')].every(icon => {
   const bounds = icon.getBoundingClientRect(), box = group.getBoundingClientRect();
   return bounds.width >= 20 && bounds.left >= box.left && bounds.right <= box.right && box.right <= innerWidth;
 })), 'each appearance icon is fully visible');
 assert.ok(await page.getByRole('button',{name:'Sign in',exact:true}).evaluate(el=>el.getBoundingClientRect().bottom <= innerHeight));
 assert.equal(await page.locator('#login-password').getAttribute('autocomplete'),'current-password');
 assert.equal(await page.getByRole('link',{name:'Forgot your password?'}).getAttribute('href'),'/forgot-password');
 assert.equal(await page.getByRole('link',{name:'Create an account'}).getAttribute('href'),'/register?plan=23');
 await noOverflow(page);
 await page.getByRole('link',{name:'Create an account'}).press('Enter');
 await page.waitForURL(origin+'/register?plan=23');
 assert.equal(await page.locator('form [name=plan]').inputValue(),'23');
});

test('mismatched recovery details stay local, can be corrected, and submit exactly once', async t => {
 const {page,fixture,requests}=await environment(t,{width:320,theme:'dark'});
 await page.goto(origin+'/forgot-password');
 await page.getByLabel('Email address').fill('existing@example.invalid');
 await page.getByRole('button',{name:'Send reset link'}).click();
 await page.getByText('If an account uses that address and email delivery is available, a reset link will arrive shortly.').waitFor();
 const {token}=await fixture({control:'last-reset-token'});
 await page.goto(origin+'/reset-password?token='+token);
 const first=page.getByLabel('New password',{exact:true});
 const second=page.getByLabel('Confirm new password',{exact:true});
 const submit=page.getByRole('button',{name:'Save new password'});
 const posts=()=>requests.filter(r=>r.path==='/reset-password'&&r.method==='POST');
 await first.fill('Synthetic correction 01');
 await second.fill('Synthetic correction 02');
 await page.locator('button[aria-controls=reset-confirm-password]').press('Enter');
 assert.equal(await first.getAttribute('type'),'password');
 assert.equal(await second.getAttribute('type'),'text');
 await submit.press('Enter');
 assert.equal(posts().length,0);
 assert.equal(await second.getAttribute('type'),'password');
 assert.equal(await second.getAttribute('aria-invalid'),'true');
 assert.equal(await second.evaluate(el=>el===document.activeElement),true);
 assert.match(await page.locator('#reset-match').innerText(),/don’t match/);
 await noOverflow(page);
 await second.fill('Synthetic correction 01');
 assert.equal(await second.getAttribute('aria-invalid'),null);
 assert.equal(await page.locator('#reset-match').innerText(),'Passwords match.');
 await first.fill('Synthetic correction 03');
 assert.equal(await page.locator('#reset-match').innerText(),'');
 await second.fill('Synthetic correction 03');
 await submit.press('Enter');
 await page.waitForURL(origin+'/login');
 assert.equal(posts().length,1);
 await page.goto(origin+'/reset-password?token='+token);
 assert.equal(await page.locator('input[type=password], [data-auth-password-toggle]').count(),0);
 assert.equal(await page.getByRole('link',{name:'Request another link'}).getAttribute('href'),'/forgot-password');
});

for (const [width, javascript, theme] of [[320, false, 'light'], [1440, true, 'dark']]) {
 test(`Published support contact connects presales and unavailable recovery at ${width}px without sending mail`, {timeout: 25000}, async t => {
  const {page,requests,responses}=await environment(t,{width,javascript,theme,pilot:'public-contact',outbound:'unbound'});
  const email='help+access@example.invalid', href='mailto:help%2Baccess@example.invalid';
  await page.goto(origin+'/');
  const jump=page.getByRole('navigation',{name:'Learn about SiteCritter'}).getByRole('link',{name:'Contact',exact:true});
  assert.equal(await jump.getAttribute('href'),'#home-contact');
  await jump.press('Enter');
  const contact=page.getByRole('region',{name:'Questions before you get started?'});
  assert.equal(await contact.getByRole('link',{name:email,exact:true}).getAttribute('href'),href);
  assert.match(await contact.innerText(),/does not place an order or create an account/);
  await noOverflow(page);
  await page.goto(origin+'/login');
  assert.equal(await page.getByRole('link',{name:email,exact:true}).getAttribute('href'),href);
  await page.getByRole('link',{name:'Forgot your password?'}).press('Enter');
  await page.waitForURL(origin+'/forgot-password');
  assert.match(await page.locator('.site-auth-intro').innerText(),/Email recovery is unavailable right now/);
  assert.equal(await page.getByRole('link',{name:email,exact:true}).getAttribute('href'),href);
  assert.equal(await page.getByRole('textbox').count(),0);
  assert.equal(await page.getByRole('button',{name:'Send reset link'}).count(),0);
  if(javascript) await page.addStyleTag({content:'html {font-size:200%}'});
  await noOverflow(page);
  assert.ok(requests.every(x=>x.method==='GET'));
  assert.ok(responses.every(x=>x.state.invoices===0&&x.state.jobs===0&&x.state.services===1));
 });
}
test('Unavailable reset offers public support without retaining the link or collecting credentials', {timeout: 25000}, async t => {
 const {page,requests,responses}=await environment(t,{width:320,javascript:false,pilot:'public-contact-reset-down',outbound:'unbound'});
 const token='ae'.repeat(32);
 const response=await page.goto(origin+'/reset-password?token='+token);
 assert.equal(response.status(),503);
 await page.getByRole('heading',{name:'Password reset unavailable'}).waitFor();
 assert.equal(await page.getByRole('link',{name:'help+access@example.invalid',exact:true}).getAttribute('href'),'mailto:help%2Baccess@example.invalid');
 assert.equal(await page.locator('.site-auth-card form,.site-auth-card input').count(),0);
 assert.equal(await page.locator('input[name=token],input[type=password]').count(),0);
 assert.doesNotMatch(await page.content(),new RegExp(token));
 assert.equal(await page.getByRole('link',{name:'Back to sign in'}).getAttribute('href'),'/login');
 await noOverflow(page);
 assert.ok(requests.every(x=>x.method==='GET'));
 assert.ok(responses.every(x=>x.state.invoices===0&&x.state.jobs===0&&x.state.services===1));
});
test('Missing and malformed support contact values never create a mail link or copy config text', {timeout: 25000}, async t => {
 for(const pilot of ['', 'invalid-public-contact']){
  const {page}=await environment(t,{javascript:false,width:320,pilot,outbound:'unbound'});
  await page.goto(origin+'/');
  assert.equal(await page.locator('#home-contact').count(),0);
  assert.equal(await page.getByRole('navigation',{name:'Learn about SiteCritter'}).getByRole('link',{name:'Contact',exact:true}).count(),0);
  await page.goto(origin+'/forgot-password');
  assert.match(await page.locator('.site-auth-intro').innerText(),/No public support email is listed here/);
  assert.equal(await page.locator('a[href^="mailto:"]').count(),0);
  assert.doesNotMatch(await page.content(),/SYNTHETIC-PRIVATE/);
  assert.equal(await page.getByRole('button',{name:'Send reset link'}).count(),0);
 }
});

for (const [width, javascript] of [[320, false], [1200, true]]) {
 test(`password recovery explains missing sender setup at ${width}px`, async t => {
  const {page} = await environment(t, {width, theme:'dark', javascript, outbound:'unbound'});
  await page.goto(origin + '/login');
  await page.getByRole('link', {name:'Forgot your password?'}).press('Enter');
  await page.waitForURL(origin + '/forgot-password');
  await page.getByRole('heading', {name:'Reset your password'}).waitFor();
  assert.match(await page.locator('.site-auth-intro').innerText(), /Email recovery is unavailable right now/);
  assert.equal(await page.getByRole('textbox').count(), 0);
  assert.equal(await page.getByRole('button', {name:'Send reset link'}).count(), 0);
  if (javascript) await page.addStyleTag({content:'html { font-size: 200%; }'});
  await noOverflow(page);
  await page.getByRole('link', {name:'Back to sign in'}).press('Enter');
  await page.waitForURL(origin + '/login');
 });
}
for(const [width,theme,javascript] of [[320,'light',false],[768,'dark',true],[1200,'light',true]])
test(`password recovery stays usable at ${width}px with JavaScript ${javascript}`,async t=>{
 const {page,fixture,requests}=await environment(t,{width,theme,javascript});
 await page.goto(origin+'/login');
 await page.getByRole('link',{name:'Forgot your password?'}).press('Enter');
 await page.waitForURL(origin+'/forgot-password');
 assert.equal(await page.getByRole('heading',{name:'Reset your password'}).count(),1);
 await noOverflow(page);
 await page.getByLabel('Email address').fill('unknown@example.invalid');
 await page.getByRole('button',{name:'Send reset link'}).click();
 await page.getByText('If an account uses that address and email delivery is available, a reset link will arrive shortly.').waitFor();
 assert.equal((await fixture({control:'last-reset-token'})).token,null);
 await page.getByLabel('Email address').fill('existing@example.invalid');
 await page.getByRole('button',{name:'Send reset link'}).click();
 await page.getByText('If an account uses that address and email delivery is available, a reset link will arrive shortly.').waitFor();
 const {token}=await fixture({control:'last-reset-token'});assert.match(token,/^[a-f0-9]{64}$/);
 await page.goto(origin+'/reset-password?token='+token);
 assert.equal(await page.getByRole('heading',{name:'Choose a new password'}).count(),1);
 if(javascript) await page.addStyleTag({content:'html { font-size: 200%; }'});
 await noOverflow(page);
 await page.getByLabel('New password',{exact:true}).fill('SYNTHETIC-RECOVERED-PASSWORD');
 await page.getByLabel('Confirm new password',{exact:true}).fill('SYNTHETIC-RECOVERED-PASSWORD');
 await page.getByRole('button',{name:'Save new password'}).press('Enter');
 await page.waitForURL(origin+'/login');
 await page.getByText('Your password has been changed. Sign in with the new password.').waitFor();
 await page.getByLabel('Email',{exact:true}).fill('existing@example.invalid');
 await page.getByLabel('Password',{exact:true}).fill('SYNTHETIC-RECOVERED-PASSWORD');
 await page.getByRole('button',{name:'Sign in',exact:true}).click();
 await page.waitForURL(origin+'/dashboard');
 assert.equal(await page.getByText('Synthetic dashboard').count(),1);
 assert.equal(requests.filter(r=>r.path==='/reset-password'&&r.method==='POST').length,1);
});

for (const [width, theme] of [[320, 'light'], [768, 'dark'], [1440, 'light']]) {
 test(`test a design locally and choose a Builder plan by keyboard at ${width}px`, async t => {
  const {page, requests} = await environment(t, {width, theme});
  await page.goto(origin);
  await page.getByRole('link', {name: 'Try a design'}).press('Enter');
  await page.waitForURL(origin + '/#builder-sample');
  const screen = page.locator('.sample-screen');
  const heading = page.locator('[data-sample-heading]');
  const business = page.locator('[name=example]:checked');
  const layout = page.locator('[name=example-layout]:checked');
  const input = page.getByLabel('Edit the headline');
  const name = page.getByLabel('Site name', {exact:true});
  const brand = screen.locator('[data-sample-brand]');
  const facts = page.getByRole('checkbox', {name:'Show quick facts'});
  const device = page.locator('[name=example-device]:checked');
  await page.keyboard.press('Tab');
  assert.equal(await device.isVisible(), width >= 768);
  assert.equal(await (width >= 768 ? device : business).evaluate(el => el === document.activeElement), true);
  await business.press('ArrowRight');
  assert.equal(await screen.getAttribute('data-scene'), 'table');
  assert.equal(await screen.getAttribute('data-layout'), 'split');
  await input.fill('Dinner on the terrace.');
  await page.locator('.sample-hero img').evaluate(img => img.decode());
  await noOverflow(page);
  if (process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR) {
   mkdirSync(process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR, {recursive:true});
   await page.locator('.home-studio').screenshot({path:resolve(process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR, `showroom-${width}.png`)});
  }
  const photo = screen.locator('.sample-hero img');
  const copy = screen.locator('.sample-copy');
  if (width >= 768) {
   const desktop = await screen.boundingBox();
   const left = await copy.boundingBox();
   assert.ok(left.x + left.width <= (await photo.boundingBox()).x + 1, 'Photo beside text');
   await device.press('ArrowRight');
   assert.equal(await device.inputValue(), 'phone');
   assert.ok(await device.evaluate(el => el.matches(':focus-visible') && parseFloat(getComputedStyle(el.parentElement).outlineWidth) >= 2));
   assert.ok((await screen.boundingBox()).width < desktop.width);
  } else {
   await page.getByRole('link', {name:'Preview', exact:true}).press('Enter');
   await page.waitForURL(origin + '/#sample-preview');
   assert.ok(await screen.evaluate(el => el === document.activeElement && el.getBoundingClientRect().top >= 0));
  }
  const top = await photo.boundingBox();
  assert.ok(top.y + top.height <= (await copy.boundingBox()).y + 1, 'Photo above text on phones');
  assert.equal(await heading.textContent(), 'Dinner on the terrace.');
  assert.match(await screen.locator('dl:visible').innerText(), /Kitchen/);
  await facts.press('Space');
  assert.equal(await screen.locator('dl:visible').count(), 0);
  const typed = '<img src=x> & friends';
  await name.fill(typed);
  assert.equal(await brand.textContent(), typed);
  assert.equal(await brand.locator('img').count(), 0);
  await input.fill(typed);
  assert.equal(await heading.textContent(), typed);
  assert.equal(await heading.locator('img').count(), 0);
  await layout.press('ArrowLeft');
  assert.equal(await screen.getAttribute('data-layout'), 'cover');
  await business.press('ArrowRight');
  assert.equal(await screen.getAttribute('data-scene'), 'studio');
  await page.locator('.sample-hero img').evaluate(img => img.decode());
  assert.equal(await input.inputValue(), 'Room to think.');
  assert.equal(await name.inputValue(), 'Form Studio');
  assert.match(await screen.locator('dl:visible').innerText(), /Designers/);
  await name.fill('W'.repeat(32));
  await input.fill('X'.repeat(64));
  await noOverflow(page);
  const scale = await page.addStyleTag({content:'html { font-size: 200%; }'});
  await noOverflow(page);
  assert.deepEqual(await page.locator('.sample-workbench, .sample-screen, .sample-screen *').evaluateAll(nodes =>
   nodes.filter(el => el.clientWidth && el.scrollWidth > el.clientWidth + 1).map(el => el.outerHTML.slice(0, 90))), []);
  assert.ok(await screen.locator('dl:visible dt').evaluateAll(labels =>
   labels.length === 3 && labels.every(label => label.clientHeight <= parseFloat(getComputedStyle(label).lineHeight) + 1)),
   'Quick facts labels stay readable at 200% text');
  await scale.evaluate(node => node.remove());
  await business.press('ArrowLeft');
  assert.equal(await name.inputValue(), typed);
  assert.equal(await input.inputValue(), typed);
  assert.equal(await facts.isChecked(), false);
  assert.equal(await screen.getAttribute('data-layout'), 'cover');
  await page.getByRole('button', {name:'Reset', exact:true}).press('Space');
  assert.equal(await heading.textContent(), 'A table for friends.');
  assert.equal(await name.inputValue(), 'Fig & Olive');
  assert.equal(await facts.isChecked(), true);
  assert.equal(await screen.getAttribute('data-layout'), 'split');
  if (width >= 768) {
   await device.press('ArrowLeft');
   assert.equal(await device.inputValue(), 'desktop');
   assert.ok((await photo.boundingBox()).x > (await copy.boundingBox()).x);
  }
  assert.equal(requests.length, 1);
  await page.getByRole('link', {name:'See Builder plans'}).press('Enter');
  await page.waitForURL(origin + '/#website-plans');
  const plans = page.locator('.site-home-plan:visible');
  const all = page.getByRole('radio', {name: 'All plans'});
  assert.ok(await all.isChecked());
  assert.equal(await plans.count(), 2);
  assert.equal(await plans.locator('[href="/register?plan=22"]').count(), 1);
  await all.press('ArrowRight');
  assert.ok(await page.getByRole('radio', {name: 'Lowest price'}).isChecked());
  assert.equal(await plans.locator('a').getAttribute('href'), '/register?plan=22');
  await page.keyboard.press('ArrowLeft');
  assert.ok(await all.isChecked());
  assert.equal(await plans.count(), 2);
  await noOverflow(page);
 });
}

test('only the chosen plan follows a Builder sample into signup', async t => {
 const {page, requests} = await environment(t, {width:1440, theme:'dark'});
 await page.goto(origin);
 await page.getByRole('link', {name:'Try a design'}).click();
 await page.getByLabel('Site name', {exact:true}).fill('Fern & Pine');
 await page.getByLabel('Edit the headline').fill('Make room for nature.');
 await page.getByRole('radio', {name:'Phone', exact:true}).check();
 await page.locator('.sample-hero img').evaluate(img => img.decode());
 if (process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR) {
  mkdirSync(process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR, {recursive:true});
  await page.locator('.home-studio').screenshot({path:resolve(process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR, 'showroom-phone.png')});
 }
 await page.getByRole('link', {name:'See Builder plans'}).click();
 await page.getByRole('link', {name:'Choose Starter'}).click();
 await page.waitForURL(origin + '/register?plan=22');
 assert.equal(await page.getByLabel('Business name', {exact:true}).inputValue(), '');
 assert.doesNotMatch(await page.evaluate(() => JSON.stringify([localStorage, sessionStorage])), /Fern|nature/);
 await register(page);
 await page.waitForURL(origin + '/catalog?plan=22#plan-22');
 assert.doesNotMatch(JSON.stringify(requests), /Fern|nature/);
 assert.equal(requests.filter(r => r.method === 'POST').length, 1);
});

test('monthly estimates respect inbox limits, exact cents and the hosting-only handoff', async t => {
 const {page, requests} = await environment(t, {width:320, theme:'dark'});
 await page.goto(origin);
 const offer = page.locator('[data-mail-offer]');
 const count = page.locator('[data-inbox-count]');
 const totals = page.locator('.home-plan-total:visible');
 assert.equal(await count.isVisible(), false);
 await offer.selectOption('24');
 await count.fill('3');
 assert.deepEqual(await totals.allTextContents(), ['With email · $24.51 / month', 'With email · $32.51 / month']);
 await noOverflow(page);
 if (process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR) {
  mkdirSync(process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR, {recursive:true});
  await page.locator('#website-plans').screenshot({path:resolve(process.env.SIGNUP_FUNNEL_SCREENSHOT_DIR, 'estimate-320.png')});
 }
 for (const invalid of ['', '0', '-1', '1.5', '11', '1e1']) {
  await count.fill(invalid);
  assert.equal(await count.getAttribute('aria-invalid'), 'true');
  assert.equal(await totals.count(), 0);
  assert.match(await page.locator('#home-estimate-note').textContent(), /1 to 10/);
 }
 await count.fill('10');
 assert.equal(await count.getAttribute('aria-invalid'), 'false');
 assert.match(await totals.first().textContent(), /\$53\.70/);
 assert.equal(await page.getByRole('link', {name:'Choose Starter'}).getAttribute('href'), '/register?plan=22');
 await offer.selectOption('');
 assert.equal(await totals.count(), 0);
 assert.equal(await count.isEnabled(), false);
 assert.equal(requests.length, 1);
});

for (const width of [320, 768, 1440]) test('Compare hosting needs, recover an empty match and keep the email estimate at ' + width, async t => {
    const {page, requests} = await environment(t, {width, theme: width === 320 ? 'dark' : 'light'});
    await page.goto(origin);
    const intent = name => page.getByRole('radio', {name, exact: true});
    const capacity = page.getByRole('combobox', {name: 'Min. storage', exact: true});
    const offer = page.getByRole('combobox', {name: 'Email estimate', exact: true});
    const count = page.getByLabel('Inboxes', {exact: true});
    const visible = page.locator('.site-home-plan:visible');
    const totals = visible.locator('.home-plan-total');
    await offer.selectOption('24');
    await count.fill('3');
    assert.match(await page.locator('#home-estimate-note').innerText(), /3 × \$4.17 = \$12.51/);
    await capacity.selectOption('25');
    assert.equal(await visible.count(), 1);
    assert.equal(await visible.getByRole('heading').innerText(), 'Your own site');
    await intent('Lowest price').press('Space');
    assert.equal(await visible.count(), 0);
    const reset = page.getByRole('button', {name: 'Show all website plans'});
    assert.ok(await reset.isVisible());
    await noOverflow(page);
    await reset.press('Enter');
    assert.ok(await intent('All plans').evaluate(e => e.checked && document.activeElement === e));
    assert.equal(await capacity.inputValue(), '0');
    assert.equal(await count.inputValue(), '3');
    assert.deepEqual(await totals.allTextContents(), ['With email · $24.51 / month', 'With email · $32.51 / month']);
    await intent('Most storage').press('Space');
    assert.equal(await visible.count(), 1);
    assert.equal(await visible.locator('a').getAttribute('href'), '/register?plan=23');
    await capacity.selectOption('25');
    await page.getByRole('link', {name:'See Builder plans'}).press('Enter');
    assert.ok(await intent('All plans').isChecked());
    assert.equal(await visible.count(), 2);
    await intent('Lowest price').press('Space');
    assert.equal(await capacity.inputValue(), '0');
    assert.equal(await visible.locator('a').getAttribute('href'), '/register?plan=22');
    assert.equal(await totals.innerText(), 'With email · $24.51 / month');
    await noOverflow(page);
    await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
    await noOverflow(page);
    assert.ok(await page.locator('.home-plan-intent label').evaluateAll(options =>
        options.every(option => option.scrollWidth <= option.clientWidth + 1)));
    assert.equal(requests.length, 1);
    await visible.locator('a').press('Enter');
    await page.waitForURL(origin + '/register?plan=22');
    assert.equal(await page.locator('[name=plan]').inputValue(), '22');
});

test('flat monthly email and approval access stay separate from an unavailable legacy plan', async t => {
 const {page, fixture} = await environment(t);
 for (const control of ['approval-plan','flat-mail']) await fixture({control});
 await page.goto(origin);
 assert.equal(await page.locator('.home-approval a').getAttribute('href'), '/login');
 assert.doesNotMatch(await page.content(), /Private team name|plan=29|Raw web hosting|plan=28/);
 await page.locator('[data-mail-offer]').selectOption('24');
 assert.equal(await page.locator('[data-inbox-count]').isVisible(), false);
 assert.deepEqual(await page.locator('.home-plan-total').allTextContents(), ['With email · $24.00 / month', 'With email · $32.00 / month']);
 await fixture({control:'no-builder'});
 await page.goto(origin);
 assert.equal(await page.locator('.home-approval a').getAttribute('href'), '/login');
 assert.equal(await page.locator('.home-studio,.home-plan-intent,[data-mail-offer],.site-home-plan').count(), 0);
 assert.doesNotMatch(await page.content(), /Private team name|Your own site|plan=2[2389]/);
});

test('without scripts the design is a static example and plan links stay usable', async t => {
 const {page} = await environment(t, {javascript:false,width:320});
 await page.goto(origin);
 assert.equal(await page.locator('.sample-screen').isVisible(), true);
 assert.equal(await page.locator('.sample-tools').isVisible(), false);
 assert.equal(await page.locator('.sample-devices').isVisible(), false);
 assert.equal(await page.locator('[data-price-tools]').isVisible(), false);
 assert.equal(await page.locator('.site-home-plan:visible a').count(), 2);
 await noOverflow(page);
});

for(const theme of ['light','dark']) test('Public Builder sample transfers focus when responsive preview controls disappear in '+theme,async t=>{
 const {page,requests}=await environment(t,{width:1440,theme});
 await page.goto(origin);
 await page.getByRole('link',{name:'Try a design'}).press('Enter');
 await page.waitForURL(origin+'/#builder-sample');
 const sample=page.locator('#builder-sample'),canvas=sample.locator('.sample-screen');
 const device=sample.locator('[name=example-device]:checked'),preview=sample.getByRole('link',{name:'Preview',exact:true});
 const title=sample.getByLabel('Edit the headline'),name=sample.getByLabel('Site name',{exact:true});
 await sample.locator('[name=example][value=table]').check();
 await title.fill('Terrace tasting menu');await name.fill('Real estate sample');
 await sample.locator('[name=example-layout][value=cover]').check();
 await sample.getByRole('checkbox',{name:'Show quick facts'}).uncheck();
 await device.focus();
 await page.keyboard.press('ArrowRight');
 assert.equal(await device.inputValue(),'phone');
 assert.equal(await device.evaluate(el=>el===document.activeElement),true);
 await page.setViewportSize({width:320,height:950});
 await sample.locator('.sample-devices').waitFor({state:'hidden'});
 await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
 assert.equal(await canvas.evaluate(el=>el===document.activeElement),true,'device control hidden by its actual container must transfer to visible preview');
 assert.equal(await device.inputValue(),'phone');
 assert.equal(await title.inputValue(),'Terrace tasting menu');
 assert.equal(await name.inputValue(),'Real estate sample');
 assert.equal(await canvas.getAttribute('data-scene'),'table');
 assert.equal(await canvas.getAttribute('data-layout'),'cover');
 assert.equal(await sample.getByRole('checkbox',{name:'Show quick facts'}).isChecked(),false);
 assert.equal(await canvas.locator('[data-sample-heading]').textContent(),'Terrace tasting menu');
 await page.keyboard.press('Tab');
 assert.equal(await sample.locator('[name=example]:checked').evaluate(el=>el===document.activeElement),true,'next Tab enters the existing sample choices');
 await preview.focus();
 assert.equal(await preview.evaluate(el=>el===document.activeElement),true);
 await page.setViewportSize({width:1440,height:950});
 await preview.waitFor({state:'hidden'});
 await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
 assert.equal(await device.evaluate(el=>el===document.activeElement),true,'compact Preview link hidden by studio container must transfer to selected visible device');
 assert.equal(await device.inputValue(),'phone');
 await page.keyboard.press('ArrowLeft');
 assert.equal(await device.inputValue(),'desktop');
 await title.focus();await page.setViewportSize({width:320,height:950});
 await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
 assert.equal(await title.evaluate(el=>el===document.activeElement),true,'unrelated active editing focus must be preserved');
 assert.equal(await title.inputValue(),'Terrace tasting menu');
 await page.setViewportSize({width:1440,height:950});
 await device.focus();await device.evaluate(el=>el.blur());
 assert.equal(await page.evaluate(()=>document.activeElement===document.body),true);
 await page.setViewportSize({width:320,height:950});
 await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
 assert.equal(await page.evaluate(()=>document.activeElement===document.body),true,'ordinary prior blur cannot cause later focus theft');
 // Exercise newer focus within the same real container transition before the
 // deferred recovery callback runs, even if that focus then returns to BODY.
 await page.setViewportSize({width:1440,height:950});
 await device.focus();
 await sample.evaluate(root=>root.addEventListener('focusout',event=>{
  if(!event.target.matches('[name=example-device]'))return;
  const input=root.querySelector('#sample-title');
  input.focus();input.blur();
 },{once:true}));
 await page.setViewportSize({width:320,height:950});
 await sample.locator('.sample-devices').waitFor({state:'hidden'});
 await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
 assert.equal(await page.evaluate(()=>document.activeElement===document.body),true,'newer focus during responsive loss must not be replaced');
 await noOverflow(page);
 assert.deepEqual(requests.map(r=>[r.method,r.path]),[['GET','/']]);
});

test('Public Builder sample transfers focus from compact Preview on expansion',async t=>{
 const {page,requests}=await environment(t,{width:320,theme:'dark'});
 await page.goto(origin);
 const sample=page.locator('#builder-sample'),preview=sample.getByRole('link',{name:'Preview',exact:true});
 const title=sample.getByLabel('Edit the headline'),device=sample.locator('[name=example-device]:checked');
 await title.fill('A compact preview');
 await preview.focus();assert.equal(await preview.evaluate(el=>el===document.activeElement),true);
 await page.setViewportSize({width:1440,height:950});
 await preview.waitFor({state:'hidden'});
 await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
 assert.equal(await device.evaluate(el=>el===document.activeElement),true,'the selected desktop preview size is the newly visible equivalent');
 assert.equal(await device.inputValue(),'desktop');
 assert.equal(await title.inputValue(),'A compact preview');
 assert.deepEqual(requests.map(r=>[r.method,r.path]),[['GET','/']]);
});

for(const theme of ['light','dark']) for(const javascript of [true,false]) test('Public pricing cards keep whole text and exact native links ('+theme+', JS '+javascript+')',{timeout:120000},async t=>{
 for(const [width,scale] of [[320,2],[390,2],[768,2],[1024,2],[320,1],[390,1],[1440,1]]){
  const {page,requests}=await environment(t,{width,theme,javascript});
  await page.goto(origin);
  await page.evaluate(scale=>document.documentElement.style.setProperty('font-size',scale*100+'%','important'),scale);
  const measure=async stage=>{
   const data=await page.locator('#website-plans').evaluate(root=>{
    const words=[],outside=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
    while(node=walker.nextNode()){
     const p=node.parentElement;if(!p?.getClientRects().length||p.closest('[hidden],script,style,option,.visually-hidden'))continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
      const edge=(p.closest('h1,h2,h3,button,a,.site-home-plan,label,.home-plan-total')||root).getBoundingClientRect();
      if(new Set(rects.map(r=>Math.round(r.y))).size>1||rects.some(r=>r.left<edge.left-1||r.right>edge.right+1||r.left<0||r.right>innerWidth))words.push([m[0],p.tagName,p.className,Math.round(p.getBoundingClientRect().width),parseFloat(getComputedStyle(p).fontSize),Math.round(edge.width)]);
     }
    }
    for(const el of root.querySelectorAll('input:not([type=hidden]),select,button,a')){
     const r=el.getBoundingClientRect(),edge=(el.closest('.site-home-plan')||root).getBoundingClientRect();
     if(r.width&&(r.left<edge.left-1||r.right>edge.right+1||r.right>innerWidth+1))outside.push([el.id||el.className,Math.round(r.width),Math.round(edge.width)]);
    }
    const arts=[...root.querySelectorAll('.site-home-plan:not([hidden])')].map(card=>{
     const art=card.querySelector('.home-plan-art').getBoundingClientRect();
     const head=card.querySelector('.home-plan-head > div').getBoundingClientRect();
     const bounds=card.getBoundingClientRect();
     return {visible:art.width>0&&art.height>0,inside:art.left>=bounds.left&&art.right<=bounds.right,
      separate:art.left>=head.right-1||art.top>=head.bottom-1||head.left>=art.right-1,
      stacked:art.top>=head.bottom-1};
    });
    return {words,outside,arts,overflow:document.documentElement.scrollWidth-innerWidth};
   });
   assert.deepEqual(data.words,[],JSON.stringify({stage,width,scale,theme,javascript}));
   assert.deepEqual(data.outside,[]);
   assert.equal(data.overflow,0);
   for(const art of data.arts){assert.ok(art.visible&&art.inside&&art.separate);if(scale===2&&width<=390)assert.equal(art.stacked,true);else if(stage==='fresh')assert.equal(art.stacked,false);}
  };
  await measure('fresh');
  assert.equal(await page.getByRole('link',{name:'Choose Starter',exact:true}).getAttribute('href'),'/register?plan=22');
  assert.equal(await page.getByRole('link',{name:'Choose Your own site',exact:true}).getAttribute('href'),'/register?plan=23');
  assert.equal(await page.locator('link[href="/assets/public-showcase.css?v=8"]').count(),1);
  if(!javascript){assert.equal(await page.locator('.home-price-tools').isVisible(),false);assert.equal(requests.length,1);continue;}
  const offer=page.getByRole('combobox',{name:'Email estimate',exact:true}),count=page.getByLabel('Inboxes',{exact:true}),capacity=page.getByRole('combobox',{name:'Min. storage',exact:true});
  const visible=page.locator('.site-home-plan:visible'),totals=visible.locator('.home-plan-total');
  await offer.selectOption('24');await count.fill('10');
  assert.equal(await totals.first().innerText(),'With email · $53.70 / month');
  await measure('ten-inboxes');
  await count.fill('11');assert.equal(await count.getAttribute('aria-invalid'),'true');
  assert.equal(await page.locator('.home-plan-total:visible').count(),0);
  await measure('invalid');
  await count.fill('3');await capacity.selectOption('25');
  assert.equal(await visible.count(),1);
  assert.equal(await visible.getByRole('link').getAttribute('href'),'/register?plan=23');
  assert.equal(await totals.innerText(),'With email · $32.51 / month');
  await measure('single-match');
  await page.getByRole('radio',{name:'Lowest price',exact:true}).press('Space');
  assert.equal(await visible.count(),0);
  await measure('empty');
  await page.getByRole('button',{name:'Show all website plans'}).press('Enter');
  assert.equal(await page.getByRole('radio',{name:'All plans',exact:true}).evaluate(el=>el.checked&&el===document.activeElement),true);
  assert.deepEqual(await totals.allTextContents(),['With email · $24.51 / month','With email · $32.51 / month']);
  await measure('recovered');
  assert.equal(requests.length,1);
 }
});
