import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

async function key(page,target){
 const count=await page.locator('a[href],button,input,select,textarea,summary,[tabindex]').count()+4;
 for(let step=0;step<count&&!(await target.evaluate(el=>el===document.activeElement));step++)await page.keyboard.press('Tab');
 if(!(await target.evaluate(el=>el===document.activeElement)))throw Error('Batch action must be reachable by Tab');
 await page.keyboard.press('Enter');
}
async function seed(context,origin,count=3){
 const ids=[];
 for(let index=1;index<=count;index++){
  const response=await context.request.post(origin+'/support-api.php',{headers:{Origin:origin},data:{action:'start',site:'browser-site-000001',client_id:'batch-browser-'+String(index).padStart(6,'0'),capability:index.toString(16).padStart(64,'a'),subject:'Batch ticket '+index,body:'Synthetic visitor text '+index}});
  if(response.status()!==201)throw Error(await response.text());ids.push(Number((await response.json()).id));
 }
 return ids;
}
async function inbox(context,origin){const r=await context.request.get(origin+'/support-api.php?action=inbox&workspace=1');return r.json();}
async function post(context,origin,body){const state=await inbox(context,origin);return context.request.post(origin+'/support-api.php',{headers:{Origin:origin,'X-CSRF-Token':state.csrf,'X-Support-User':String(state.user_id)},data:{workspace:1,...body}});}
async function prepare(page,origin){
 await page.goto(origin+'/support/?workspace=1');await page.locator('#inbox button').first().waitFor();
 await key(page,page.locator('#support-batch>summary'));await page.locator('#batch-choices input').first().waitFor({state:'visible'});
}
async function review(page,status='pending'){
 for(const choice of await page.locator('#batch-choices input').all())await choice.check();
 await page.locator('#batch-status').selectOption(status);await key(page,page.getByRole('button',{name:'Review selected changes',exact:true}));
 await page.locator('#batch-confirmation').waitFor({state:'visible'});
}

export function registerSupportBatchCases({test,assert,environment}){
 for(const width of [320,1440])test(`reviewed batch triage updates status and assignment without losing an unsent reply at ${width}px`,{timeout:60000},async t=>{
  const {context,agent,origin,fixture}=await environment(t,width);const ids=await seed(context,origin);
  await agent.emulateMedia({colorScheme:width===320?'dark':'light'});await prepare(agent,origin);
  await key(agent,agent.locator('#inbox button').filter({hasText:'Batch ticket 1'}));await agent.getByRole('heading',{name:'Batch ticket 1',exact:true}).waitFor();
  await agent.getByLabel('Reply',{exact:true}).fill('Keep this unsent reply while updating tickets');
  const choices=agent.locator('#batch-choices input');await choices.nth(1).check();await choices.nth(2).check();
  await agent.locator('#batch-status').selectOption('resolved');await agent.locator('#batch-assignment').selectOption('1');
  const before=JSON.parse(fixture('counts'));
  await key(agent,agent.getByRole('button',{name:'Review selected changes',exact:true}));assert.equal(await agent.locator('#batch-reviewed li').count(),2);
  assert.equal(await agent.locator('#batch-heading').evaluate(el=>el===document.activeElement),true);
  assert.match(await agent.locator('#batch-reviewed').innerText(),/Open → Resolved/);
  await key(agent,agent.getByRole('button',{name:'Back to selection',exact:true}));assert.equal(await agent.locator('#batch-choices input:checked').count(),2);
  await key(agent,agent.getByRole('button',{name:'Review selected changes',exact:true}));
  if(process.env.SUPPORT_BATCH_SCREENSHOT_DIR){mkdirSync(process.env.SUPPORT_BATCH_SCREENSHOT_DIR,{recursive:true});await agent.screenshot({path:resolve(process.env.SUPPORT_BATCH_SCREENSHOT_DIR,'review-'+width+'.png'),fullPage:true});}
  await key(agent,agent.getByRole('button',{name:'Apply reviewed changes',exact:true}));await agent.locator('#batch-feedback').filter({hasText:'2 tickets updated; 0 already matched.'}).waitFor();
  assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Keep this unsent reply while updating tickets');
  const result=await inbox(context,origin);for(const id of ids.slice(0,2)){const row=result.tickets.find(row=>Number(row.id)===id);assert.equal(row.status,'resolved');assert.equal(Number(row.assigned_user_id),1);assert.equal(Number(row.version),2);}
  assert.equal(result.tickets.find(row=>Number(row.id)===ids[2]).status,'open');
  const after=JSON.parse(fixture('counts'));assert.equal(after.messages,before.messages);assert.equal(after.events,before.events+2);
  await agent.evaluate(()=>document.documentElement.style.fontSize='200%');assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 });
 test('batch conflict refuses every reviewed row and offers explicit selection recovery',{timeout:45000},async t=>{
  const {context,agent,origin}=await environment(t,390);const ids=await seed(context,origin,2);await prepare(agent,origin);await review(agent);
  assert.equal((await post(context,origin,{action:'update',conversation:ids[1],version:1,status:'resolved'})).status(),200);
  await key(agent,agent.getByRole('button',{name:'Apply reviewed changes',exact:true}));await agent.locator('#batch-feedback').filter({hasText:'Nothing in this batch was updated.'}).waitFor();
  const rows=(await inbox(context,origin)).tickets;assert.equal(rows.find(row=>Number(row.id)===ids[0]).status,'open');assert.equal(Number(rows.find(row=>Number(row.id)===ids[0]).version),1);
  assert.equal(await agent.locator('#batch-apply').isDisabled(),true);
  await key(agent,agent.getByRole('button',{name:'Clear selection and reload queue',exact:true}));await agent.locator('#batch-feedback').filter({hasText:'Selection cleared.'}).waitFor();
  assert.equal(await agent.locator('#batch-choices input:checked').count(),0);
 });
 for(const mode of ['lost','malformed','wrong-scope'])test(`batch ${mode} result pauses mutation and never automatically retries`,{timeout:45000},async t=>{
  const {context,agent,origin,fixture}=await environment(t,390);await seed(context,origin,2);await prepare(agent,origin);await review(agent);
  let writes=0;await agent.route('**/support-api.php',async route=>{
   const request=route.request();if(request.method()!=='POST'||request.postDataJSON()?.action!=='batch-update')return route.continue();
   writes++;const response=await route.fetch();assert.equal(response.status(),200);
   if(mode==='lost')return route.abort();
   const result=mode==='malformed'?{}:await response.json();if(mode==='wrong-scope')result.tickets[0].workspace_id=2;
   return route.fulfill({status:200,contentType:'application/json',body:JSON.stringify(result)});
  });
  await key(agent,agent.getByRole('button',{name:'Apply reviewed changes',exact:true}));await agent.locator('#batch-feedback').filter({hasText:'could not be confirmed'}).waitFor();
  assert.equal(await agent.locator('#batch-apply').isDisabled(),true);assert.equal(writes,1);
  const saved=JSON.parse(fixture('counts'));const rows=(await inbox(context,origin)).tickets;assert.ok(rows.every(row=>row.status==='pending'&&Number(row.version)===2));
  await agent.locator('#batch-apply').evaluate(button=>button.click());assert.equal(writes,1);assert.deepEqual(JSON.parse(fixture('counts')),saved);
  await key(agent,agent.getByRole('button',{name:'Clear selection and reload queue',exact:true}));await agent.locator('#batch-feedback').filter({hasText:'Selection cleared.'}).waitFor();
  if(mode==='lost'){
   await agent.unroute('**/support-api.php');await review(agent);
   await key(agent,agent.getByRole('button',{name:'Apply reviewed changes',exact:true}));await agent.locator('#batch-feedback').filter({hasText:'0 tickets updated; 2 already matched.'}).waitFor();
   assert.deepEqual(JSON.parse(fixture('counts')),saved);
  }
 });
 test('batch API keeps CSRF current-account and workspace fences before any mutation',{timeout:30000},async t=>{
  const {context,origin,fixture}=await environment(t,390);const ids=await seed(context,origin,2);const current=await inbox(context,origin),before=JSON.parse(fixture('counts'));
  const data={action:'batch-update',workspace:1,tickets:ids.map(id=>({id,version:1})),status:'pending',assignment:'keep'};
  const missing=await context.request.post(origin+'/support-api.php',{headers:{Origin:origin,'X-Support-User':String(current.user_id)},data});assert.equal(missing.status(),403);
  const switched=await context.request.post(origin+'/support-api.php',{headers:{Origin:origin,'X-CSRF-Token':current.csrf,'X-Support-User':'999'},data});assert.equal(switched.status(),401);
  const foreign=await post(context,origin,{...data,workspace:2});assert.equal(foreign.status(),404);
  assert.deepEqual(JSON.parse(fixture('counts')),before);assert.ok((await inbox(context,origin)).tickets.every(ticket=>ticket.status==='open'&&Number(ticket.version)===1));
 });
 test('batch deadline keeps a committed but late acknowledgement unconfirmed without another write',{timeout:45000},async t=>{
  const {context,agent,origin,fixture}=await environment(t,390);await seed(context,origin,2);await prepare(agent,origin);await review(agent);
  await agent.clock.install();let release,arrived;const gate=new Promise(resolve=>release=resolve),ready=new Promise(resolve=>arrived=resolve);let writes=0;
  await agent.route('**/support-api.php',async route=>{if(route.request().method()!=='POST'||route.request().postDataJSON()?.action!=='batch-update')return route.continue();writes++;const response=await route.fetch();assert.equal(response.status(),200);arrived();await gate;await route.fulfill({response});});
  try{
   await key(agent,agent.getByRole('button',{name:'Apply reviewed changes',exact:true}));await ready;const saved=JSON.parse(fixture('counts'));
   await agent.clock.fastForward(20001);await agent.locator('#batch-feedback').filter({hasText:'could not be confirmed'}).waitFor();
   assert.equal(await agent.locator('#batch-apply').isDisabled(),true);assert.equal(writes,1);
   const finished=agent.waitForEvent('requestfinished',{predicate:request=>request.method()==='POST'&&request.postDataJSON()?.action==='batch-update'});release();await finished;
   assert.equal(await agent.locator('#batch-apply').isDisabled(),true);assert.match(await agent.locator('#batch-feedback').innerText(),/could not be confirmed/);assert.deepEqual(JSON.parse(fixture('counts')),saved);
  }finally{release();}
 });
 test('batch late access errors cannot clear the new workspace or its unsent reply',{timeout:45000},async t=>{
  const {context,agent,origin,fixture}=await environment(t,390);fixture('batch-second-workspace');await seed(context,origin,2);
  const other=await context.request.post(origin+'/support-api.php',{headers:{Origin:origin},data:{action:'start',site:'batch-second-site',client_id:'batch-other-workspace001',capability:'e'.repeat(64),subject:'Second workspace ticket',body:'Synthetic second workspace visitor'}});assert.equal(other.status(),201);
  await prepare(agent,origin);await review(agent);let release,arrived;const gate=new Promise(resolve=>release=resolve),ready=new Promise(resolve=>arrived=resolve);
  await agent.route('**/support-api.php',async route=>{if(route.request().method()!=='POST'||route.request().postDataJSON()?.action!=='batch-update')return route.continue();arrived();await gate;await route.fulfill({status:401,contentType:'application/json',body:JSON.stringify({error:'Synthetic expired old request'})});});
  try{
   await key(agent,agent.getByRole('button',{name:'Apply reviewed changes',exact:true}));await ready;
   await agent.getByLabel('Support workspace',{exact:true}).selectOption('4');await key(agent,agent.getByRole('button',{name:'Open workspace',exact:true}));
   await agent.locator('#inbox button').filter({hasText:'Second workspace ticket'}).waitFor();assert.equal(await agent.locator('#batch-choices').innerText().then(text=>text.includes('Batch ticket 1')),false);
   await key(agent,agent.locator('#inbox button').filter({hasText:'Second workspace ticket'}));
   const heading=agent.getByRole('heading',{name:'Second workspace ticket',exact:true});
   // A reply field can be present before the new ticket's asynchronously loaded details.
   await heading.waitFor({state:'visible'});
   await agent.getByLabel('Reply',{exact:true}).fill('Keep the new workspace reply');
   const finished=agent.waitForEvent('requestfinished',{predicate:request=>request.method()==='POST'&&request.postDataJSON()?.action==='batch-update'});release();await finished;await agent.waitForTimeout(100);
   assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Keep the new workspace reply');assert.equal(await heading.isVisible(),true);
   assert.match(await agent.locator('#batch-count').textContent(),/^No tickets selected/);
  }finally{release();}
 });
 test('batch selection is bounded at twenty and its full review survives queue pagination',{timeout:45000},async t=>{
  const {agent,origin,fixture}=await environment(t,390);fixture('many-tickets');await prepare(agent,origin);
  const choices=agent.locator('#batch-choices input');for(let index=0;index<20;index++)await choices.nth(index).check();
  await choices.nth(20).click();assert.equal(await choices.nth(20).isChecked(),false);assert.equal(await agent.locator('#batch-choices input:checked').count(),20);
  await key(agent,agent.getByRole('button',{name:'Older tickets',exact:true}));await agent.waitForFunction(()=>document.querySelector('#batch-choices input:checked')===null);
  await agent.locator('#batch-status').selectOption('pending');await key(agent,agent.getByRole('button',{name:'Review selected changes',exact:true}));
  assert.equal(await agent.locator('#batch-reviewed li').count(),20);assert.match(await agent.locator('#batch-count').innerText(),/^20 of 20/);
  await key(agent,agent.locator('[data-batch-remove]').first());await agent.locator('#batch-feedback').filter({hasText:'removed.'}).waitFor();
  assert.match(await agent.locator('#batch-count').innerText(),/^19 of 20/);assert.equal(await agent.locator('#batch-confirmation').isVisible(),false);
  await key(agent,agent.getByRole('button',{name:'Clear all selections',exact:true}));assert.match(await agent.locator('#batch-count').innerText(),/^No tickets selected/);
 });
}
