import assert from 'node:assert/strict';
import {spawn,spawnSync} from 'node:child_process';
import {once} from 'node:events';
import {cpSync,mkdtempSync,mkdirSync,readFileSync,writeFileSync,rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join,resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';
import http from 'node:http';
import https from 'node:https';
import net from 'node:net';
import {before,after,test} from 'node:test';
import {registerStaffConversationCases} from './staff-conversation-cases.mjs';
const root=fileURLToPath(new URL('../..',import.meta.url));
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const php=process.env.PHP_BINARY||'php';let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium',args:['--ignore-certificate-errors']});});
after(async()=>{await browser?.close();});
function run(args){const p=spawnSync(php,args,{encoding:'utf8'});assert.equal(p.status,0,p.stderr);assert.equal(p.stderr,'');return p.stdout;}
async function port(){const server=net.createServer();server.listen(0,'127.0.0.1');await once(server,'listening');const n=server.address().port;await new Promise(r=>server.close(r));return n;}
async function environment(t,options={}){
 const directory=mkdtempSync(join(tmpdir(),'sc-staff-support-'));writeFileSync(join(directory,'.support-browser-fixture'),'synthetic\n');
 for(const name of ['src','views'])cpSync(join(root,name),join(directory,name),{recursive:true});mkdirSync(join(directory,'bootstrap'));mkdirSync(join(directory,'public'));
 cpSync(join(root,'public/support'),join(directory,'public/support'),{recursive:true});cpSync(join(root,'public/assets'),join(directory,'public/assets'),{recursive:true});cpSync(join(root,'public/support-api.php'),join(directory,'public/support-api.php'));
 const cert=spawnSync('openssl',['req','-x509','-newkey','rsa:2048','-nodes','-subj','/CN=localhost','-days','1','-keyout',join(directory,'key.pem'),'-out',join(directory,'cert.pem')],{encoding:'utf8'});assert.equal(cert.status,0,cert.stderr);
 let backend;const proxy=https.createServer({key:readFileSync(join(directory,'key.pem')),cert:readFileSync(join(directory,'cert.pem'))},(req,res)=>{const upstream=http.request({hostname:'127.0.0.1',port:backend,path:req.url,method:req.method,headers:req.headers},response=>{res.writeHead(response.statusCode,response.headers);response.pipe(res);});upstream.on('error',()=>{res.writeHead(502);res.end();});req.pipe(upstream);});proxy.listen(0,'127.0.0.1');await once(proxy,'listening');const origin='https://localhost:'+proxy.address().port;
 run([join(root,'tests/Fixtures/SupportBrowser.php'),directory,'seed',origin]);
 const sql=query=>run(['-r',`$db=new PDO('sqlite:'+${JSON.stringify(directory+'/fixture.sqlite')});$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$db->exec(${JSON.stringify(query)});`].map(s=>s.replace("'sqlite:'+","'sqlite:'.")));
 sql("CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT);INSERT INTO customers VALUES(1,'Client A'),(2,'Client B');CREATE TABLE platform_owner(singleton INTEGER PRIMARY KEY,user_id INTEGER);INSERT INTO platform_owner VALUES(1,3);CREATE TABLE platform_super_admin_grants(user_id INTEGER PRIMARY KEY);UPDATE fixture_actor SET user_id=3;INSERT INTO support_sites VALUES(3,3,'staff-native-000003','SiteCritter requests','"+origin+"',1)");
 const bootstrap=`<?php
 declare(strict_types=1);
 $root=dirname(__DIR__);require_once $root.'/src/Support/helpers.php';spl_autoload_register(static function(string $class)use($root):void{if(str_starts_with($class,'App\\\\')){$path=$root.'/src/'.str_replace('\\\\','/',substr($class,4)).'.php';if(is_file($path))require_once $path;}});
 final class StaffFixtureAuth extends App\\Services\\AuthService {
 public function __construct(private PDO $db){}
 public function user():?array{return $this->refreshUser();}
 public function refreshUser():?array{$state=$this->db->query('SELECT * FROM fixture_actor')->fetch(PDO::FETCH_ASSOC);$mode=(int)$state['support_mode'];if($mode===1)$_SESSION['customer_support_session']=['fixture'=>true];else unset($_SESSION['customer_support_session']);if($mode===2)$_SESSION['admin_customer_preview']=['fixture'=>true];else unset($_SESSION['admin_customer_preview']);$q=$this->db->prepare('SELECT * FROM users WHERE id=? AND is_active=1');$q->execute([$state['user_id']]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)return null;$q=$this->db->prepare('SELECT r.name FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=?');$q->execute([$row['id']]);$row['roles']=$q->fetchAll(PDO::FETCH_COLUMN);return $row;}
 public function refreshRealUser():?array{return $this->refreshUser();}
 public function inCustomerSupport():bool{return (int)$this->db->query('SELECT support_mode FROM fixture_actor')->fetchColumn()===1;}
 }
 final class StaffFixtureApp extends App\\Application{private App\\Services\\AuthService $identity;public function __construct(array $config){parent::__construct($config);$this->identity=new StaffFixtureAuth($this->db()->pdo());}public function auth():App\\Services\\AuthService{return $this->identity;}}
 $app=new StaffFixtureApp(['name'=>'SiteCritter','url'=>getenv('SUPPORT_PUBLIC_ORIGIN'),'db'=>['dsn'=>'sqlite:'.$root.'/fixture.sqlite','user'=>'','pass'=>'','options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]],'paths'=>['views'=>$root.'/views'],'customer_support_enabled'=>false]);$app->router()->get('/admin/support',static function(App\\Http\\Request $request,App\\Application $app):App\\Http\\Response{return(new App\\Controllers\\AdminSupportInboxController($app))->index();});return $app;
 `;
 writeFileSync(join(directory,'bootstrap/app.php'),bootstrap);
 writeFileSync(join(directory,'public/router.php'),`<?php if(is_file(__DIR__.parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)))return false;session_start();$app=require dirname(__DIR__).'/bootstrap/app.php';$app->router()->dispatch(App\\Http\\Request::capture(),$app)->send();`);
 const setup=run(['-r',`$app=require ${JSON.stringify(directory+'/bootstrap/app.php')};$desk=new App\\SupportDesk\\Desk($app->db()->pdo());$client=$desk->start('browser-site-000001','client-creation-0001',str_repeat('a',64),'PRIVATE CUSTOMER WEBSITE','Private client body');$native=$desk->start('staff-native-000003','native-creation-0001',str_repeat('b',64),'Platform account question','A SiteCritter requester needs help.');$db=$app->db()->pdo();$s=$db->prepare('INSERT INTO support_conversations(workspace_id,site_id,requester_hash,requester_expires,creation_key,subject,status,created_at,updated_at) VALUES(3,3,?,?,?,?,?,?,?)');for($i=0;$i<101;$i++)$s->execute([str_repeat('c',64),time()+86400,'staff-paging-'.sprintf('%04d',$i),'Queued request '.$i,'open',time(),time()]);echo json_encode(['native'=>$native['id'],'client'=>$client['id']]);`]);const ids=JSON.parse(setup);
 const startBackend=()=>{
  const child=spawn(php,['-d','opcache.jit=0','-d','opcache.jit_buffer_size=0','-d','display_errors=0','-d','session.save_path='+directory,'-S','127.0.0.1:'+backend,'-t',join(directory,'public'),join(directory,'public/router.php')],{env:{...process.env,SUPPORT_PUBLIC_ORIGIN:origin,SUPPORT_LEGACY_WORKSPACE_SETUP_ENABLED:'0',SUPPORT_TRUSTED_DEVICES_ENABLED:'0'},stdio:['ignore','ignore','pipe']});
  const run={child,exit:once(child,'exit'),stderr:''};
  child.stderr.on('data',chunk=>run.stderr+=chunk);
  return run;
 };
 backend=options.firstBackendPort??await port();
 let running=startBackend(),bindRetries=0,ready=false;
 const context=await browser.newContext({viewport:{width:options.width||390,height:950},ignoreHTTPSErrors:true,javaScriptEnabled:options.javascript!==false,colorScheme:options.dark?'dark':'light'});
 t.after(async()=>{await context.close();running.child.kill();await running.exit;proxy.closeAllConnections();await new Promise(r=>proxy.close(r));rmSync(directory,{recursive:true,force:true});assert.doesNotMatch(running.stderr,/PHP (?:Warning|Fatal|Parse|Deprecated)/);});
 await context.route('https://cdn.jsdelivr.net/**',route=>route.fulfill({contentType:'text/css',body:readFileSync(process.env.FORMS_BOOTSTRAP_CSS)}));
 for(let attempt=0;attempt<60;attempt++){
  if(running.child.exitCode!==null||running.child.signalCode!==null){
   await running.exit;
   const bindFailure='Failed to listen on 127.0.0.1:'+backend+' (reason: Address already in use)';
   if(!running.stderr.includes(bindFailure)||bindRetries>=4) assert.fail('Private server exited before readiness: '+running.stderr);
   bindRetries++;
   backend=await port();
   running=startBackend();
  }
  // Do not send requests to a port until this PHP child has actually bound it.
  if(running.stderr.includes('(http://127.0.0.1:'+backend+') started')){
   try{if((await context.request.get(origin+'/admin/support',{maxRedirects:0,timeout:1000})).status()===200){ready=true;break;}}catch{}
  }
  await new Promise(r=>setTimeout(r,50));
 }
 assert.ok(ready,'Private server failed to start: '+running.stderr);
 const state=()=>JSON.parse(run(['-r',`$db=new PDO('sqlite:'+${JSON.stringify(directory+'/fixture.sqlite')});echo json_encode(['messages'=>(int)$db->query('SELECT COUNT(*) FROM support_messages')->fetchColumn(),'ticket'=>$db->query('SELECT status,assigned_user_id,version FROM support_conversations WHERE id=${ids.native}')->fetch(PDO::FETCH_ASSOC)]);`.replace("'sqlite:'+","'sqlite:'.")]));
 return {context,origin,ids,sql,state,directory,bindRetries};
}
registerStaffConversationCases(environment);
test('staff batch triage stays in-house and clears its selected evidence after staff authority is revoked',{timeout:45000},async t=>{
 const e=await environment(t,{width:390});const page=await e.context.newPage();await page.goto(e.origin+'/admin/support');
 await page.locator('#inbox button').first().waitFor();await page.locator('#support-batch>summary').press('Enter');
 const choices=page.locator('#batch-choices input');await choices.nth(0).check();await choices.nth(1).check();
 assert.equal(await page.getByText('PRIVATE CUSTOMER WEBSITE',{exact:true}).count(),0);
 await page.locator('#batch-status').selectOption('pending');await page.locator('#batch-assignment').selectOption('3');
 const before=e.state();await page.getByRole('button',{name:'Review selected changes',exact:true}).press('Enter');
 assert.equal(await page.locator('#batch-reviewed li').count(),2);await page.getByRole('button',{name:'Apply reviewed changes',exact:true}).press('Enter');
 await page.locator('#batch-feedback').filter({hasText:'2 tickets updated; 0 already matched.'}).waitFor();
 const after=e.state();assert.equal(after.messages,before.messages);assert.deepEqual(after.ticket,before.ticket);
 const headers={'X-SiteCritter-Support-Surface':'admin-panel'};
 const queue=await e.context.request.get(e.origin+'/support-api.php?action=inbox&workspace=3',{headers});
 assert.equal(queue.status(),200);assert.equal((await queue.json()).tickets.filter(ticket=>ticket.status==='pending'&&Number(ticket.assigned_user_id)===3).length,2);
 await choices.nth(0).check();e.sql('DELETE FROM user_roles WHERE user_id=3;UPDATE platform_owner SET user_id=4');
 await page.getByRole('button',{name:'Filter tickets',exact:true}).press('Enter');await page.locator('#support-batch').waitFor({state:'hidden'});
 assert.equal(await page.locator('#batch-choices').textContent(),'');assert.equal(await page.locator('#batch-reviewed').textContent(),'');
});
for(const options of [{width:390,dark:false},{width:1440,dark:true}])test(`staff inbox keeps queue actions direct with optional guidance ${options.width}`,{timeout:60000},async t=>{
 const e=await environment(t,options),page=await e.context.newPage();const errors=[];page.on('pageerror',error=>errors.push(error.message));await page.goto(e.origin+'/admin/support');
 await page.getByText('Connected. Messages are saved on the server.',{exact:true}).waitFor();
 const shell=readFileSync(join(root,'public/support/index.html'),'utf8').split('<!-- support-inbox-content:start -->')[1].split('<!-- support-inbox-content:end -->')[0];
 const contracts=await page.evaluate(markup=>{const template=document.createElement('template');template.innerHTML=markup;return {missing:[...template.content.querySelectorAll('[id]')].filter(el=>document.querySelectorAll('[id="'+el.id+'"]').length!==1).map(el=>el.id),formChanges:[...template.content.querySelectorAll('form')].filter(form=>{const current=document.getElementById(form.id);return !current||current.tagName!=='FORM'||current.getAttribute('method')!==form.getAttribute('method')||current.getAttribute('action')!==form.getAttribute('action');}).map(el=>el.id)};},shell);
 assert.deepEqual(contracts,{missing:[],formChanges:[]});

 assert.equal(await page.locator('.staff-inbox-guidance').getAttribute('open'),null);assert.equal(await page.locator('.staff-inbox-preferences').getAttribute('open'),null);
 assert.equal(await page.getByRole('link',{name:'Open standalone support app',exact:true}).getAttribute('href'),'/support/');
 assert.equal(await page.getByRole('button',{name:'Filter tickets',exact:true}).isVisible(),true);assert.equal(await page.getByRole('button',{name:'Older tickets',exact:true}).isEnabled(),true);
 assert.equal(await page.locator('#inbox button').count(),100);assert.equal(await page.locator('#inbox').textContent().then(t=>t.includes('PRIVATE CUSTOMER WEBSITE')),false);
 await page.getByRole('button',{name:'Older tickets',exact:true}).click();await page.getByRole('button',{name:/Ticket #\d+ · Platform account question/}).waitFor();
 await page.getByRole('button',{name:/Ticket #\d+ · Platform account question/}).click();await page.getByRole('heading',{name:'Platform account question',exact:true}).waitFor();
 const before=e.state();await page.getByText('How to work through the queue',{exact:true}).press('Enter');await page.getByText('How to work through the queue',{exact:true}).press('Enter');assert.deepEqual(e.state(),before);
 await page.getByRole('link',{name:'Conversation',exact:true}).press('Enter');assert.equal(await page.locator('#subject').evaluate(el=>document.activeElement===el),true);
 assert.ok((await page.getByLabel('Reply',{exact:true}).boundingBox()).height>=159);
 await page.getByLabel('Reply',{exact:true}).fill('A reply to the SiteCritter requester.');await page.getByRole('button',{name:'Send',exact:true}).click();await page.locator('#messages').getByText('A reply to the SiteCritter requester.',{exact:true}).waitFor();
 await page.getByLabel('Internal note (agents only)',{exact:true}).check();await page.getByLabel('Reply',{exact:true}).fill('PRIVATE STAFF NOTE');await page.getByRole('button',{name:'Send',exact:true}).click();await page.locator('#messages').getByText('PRIVATE STAFF NOTE',{exact:true}).waitFor();
 const visitors=await e.context.request.post(e.origin+'/support-api.php',{headers:{Origin:e.origin},data:{action:'visitor-history',site:'staff-native-000003',workspace:3,conversation:e.ids.native,capability:'b'.repeat(64)}});assert.equal(visitors.status(),200);assert.equal((await visitors.text()).includes('PRIVATE STAFF NOTE'),false);
 const unchanged=e.state();await page.getByRole('button',{name:'Choose me',exact:true}).click();assert.deepEqual(e.state(),unchanged);await page.getByLabel('Status',{exact:true}).selectOption('pending');await Promise.all([page.waitForResponse(response=>response.url().endsWith('/support-api.php')&&response.request().method()==='POST'&&JSON.parse(response.request().postData()||'{}').action==='update'),page.getByRole('button',{name:'Update ticket',exact:true}).click()]);
 assert.equal(e.state().ticket.status,'pending');assert.equal(Number(e.state().ticket.assigned_user_id),3);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 const denied=await e.context.request.get(e.origin+'/support-api.php?action=inbox&workspace=1',{headers:{'X-SiteCritter-Support-Surface':'admin-panel'}});assert.equal(denied.status(),403);assert.equal((await denied.text()).includes('PRIVATE CUSTOMER WEBSITE'),false);
 await page.waitForLoadState('networkidle');
 await page.getByLabel('Ticket status',{exact:true}).selectOption('pending');await page.getByRole('button',{name:'Filter tickets',exact:true}).click();await page.waitForFunction(()=>document.querySelector('#inbox').children.length===1);
 await page.getByLabel('Search by subject or ticket number',{exact:true}).fill('Platform account');await page.locator('#apply-search').click();await page.waitForFunction(()=>document.querySelector('#ticket-search-summary').textContent.includes('Platform account'));assert.equal(await page.locator('#inbox button').count(),1);
 const reset=page.getByRole('button',{name:'Reset queue filters',exact:true});const unchangedQueue=e.state();
 await reset.press('Enter');await page.getByText('Queue filters reset. 100 tickets on this page.',{exact:true}).waitFor();
 assert.equal(await page.locator('#ticket-search').evaluate(el=>document.activeElement===el&&el.value===''),true);
 for(const id of ['ticket-filter-status','ticket-filter-assignment','ticket-filter-reading'])assert.equal(await page.locator('#'+id).inputValue(),'');
 assert.equal(await page.locator('#inbox button').count(),100);assert.deepEqual(e.state(),unchangedQueue);
 await page.getByLabel('Search by subject or ticket number',{exact:true}).fill('Platform account');await page.locator('#apply-search').click();await page.waitForFunction(()=>document.querySelector('#ticket-search-summary').textContent.includes('Platform account'));
 await page.locator('#clear-search').click();await page.waitForFunction(()=>document.querySelector('#ticket-search').value==='');
 await page.evaluate(()=>window.scrollTo(0,0));
 if(process.env.STAFF_SUPPORT_SCREENSHOTS){mkdirSync(process.env.STAFF_SUPPORT_SCREENSHOTS,{recursive:true});await page.screenshot({path:join(process.env.STAFF_SUPPORT_SCREENSHOTS,'staff-'+options.width+'.png'),fullPage:true});}
 assert.deepEqual(errors,[]);
});

test('staff route and real API recheck role, current account and customer support mode',{timeout:60000},async t=>{
 const e=await environment(t);const page=await e.context.newPage();
 await page.goto(e.origin+'/admin/support?workspace=3&ticket='+e.ids.native);
 await page.getByRole('heading',{name:'Platform account question'}).waitFor();
 assert.equal(await page.locator('#support-signin').getAttribute('href'),'/login?support_return=admin');
 const headers={'X-SiteCritter-Support-Surface':'admin-panel'};
 for(const [sql,routeStatus,apiStatus] of [
  ['UPDATE fixture_actor SET user_id=1',403,403],
  ['UPDATE fixture_actor SET user_id=3,support_mode=1',403,403],
  ['UPDATE fixture_actor SET user_id=3,support_mode=2',403,403],
  ['UPDATE fixture_actor SET user_id=3,support_mode=0;DELETE FROM user_roles WHERE user_id=3;UPDATE platform_owner SET user_id=4',403,403],
 ]){e.sql(sql);const page=await e.context.request.get(e.origin+'/admin/support',{maxRedirects:0});assert.equal(page.status(),routeStatus);assert.equal((await page.text()).includes('id="reply"'),false);const api=await e.context.request.get(e.origin+'/support-api.php?action=inbox&workspace=3',{headers});assert.equal(api.status(),apiStatus);assert.equal((await api.text()).includes('Platform account question'),false);}
 e.sql('INSERT INTO user_roles VALUES(3,1);UPDATE users SET is_active=0 WHERE id=3');const inactive=await e.context.request.get(e.origin+'/admin/support?workspace=3&ticket='+e.ids.native,{maxRedirects:0});assert.equal(inactive.status(),302);assert.equal(inactive.headers().location,'/login?support_return=admin');assert.equal((await e.context.request.get(e.origin+'/support-api.php?action=inbox&workspace=3',{headers})).status(),401);
});

for(const width of [320,390])test(`native help and shortcuts remain usable at ${width}px ${width===320?'dark':'light'} with 200 percent text`,{timeout:60000},async t=>{
 const e=await environment(t,{width,javascript:false,dark:width===320}),page=await e.context.newPage();await page.goto(e.origin+'/admin/support');await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 assert.equal(await page.locator('.staff-inbox-guidance').getAttribute('open'),null);assert.equal(await page.getByRole('link',{name:'Open standalone support app',exact:true}).isVisible(),true);assert.equal(await page.getByRole('button',{name:'Filter tickets',exact:true}).isVisible(),true);
 const before=e.state();await page.getByText('How to work through the queue',{exact:true}).press('Enter');assert.notEqual(await page.locator('.staff-inbox-guidance').getAttribute('open'),null);assert.deepEqual(e.state(),before);
 await page.getByRole('link',{name:'Tickets',exact:true}).press('Enter');assert.equal(await page.locator('#staff-support-queue').evaluate(el=>document.activeElement===el),true);assert.equal(await page.locator('.staff-inbox-no-script').isVisible(),true);assert.match(await page.locator('.staff-inbox-no-script').textContent(),/JavaScript is needed to load tickets/);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('staff can copy an authorized ticket link without changing the reply or exposing private state', {timeout:60000}, async t=>{
 const occupied=net.createServer();
 occupied.listen(0,'127.0.0.1');await once(occupied,'listening');
 t.after(()=>new Promise(resolve=>occupied.close(resolve)));
 const e=await environment(t,{width:390,firstBackendPort:occupied.address().port});
 assert.equal(e.bindRetries,1);
 await e.context.addInitScript(()=>{
  Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:async text=>{
   if(window.denyTicketClipboard)throw new DOMException('Clipboard denied','NotAllowedError');
   window.copiedTicketLink=text;
  }}});
 });
 const page=await e.context.newPage();await page.goto(e.origin+'/admin/support');
 const copy=page.getByRole('button',{name:'Copy ticket link',exact:true});
 await page.locator('#inbox button').first().waitFor();
 assert.equal(await copy.isVisible(),false);
 await page.getByRole('button',{name:'Older tickets',exact:true}).click();
 await page.getByRole('button',{name:/Ticket #\d+ · Platform account question/}).click();
 await copy.waitFor();
 const reply=page.getByLabel('Reply',{exact:true});await reply.fill('Private unsent reply to preserve');
 const before=e.state();
 await copy.press('Enter');
 await page.locator('#ticket-link-status').filter({hasText:'Ticket link copied.'}).waitFor();
 const href=await page.evaluate(()=>window.copiedTicketLink);
 assert.equal(href,e.origin+'/admin/support?workspace=3&ticket='+e.ids.native);
 assert.equal(await reply.inputValue(),'Private unsent reply to preserve');
 assert.deepEqual(e.state(),before);
 const reused=await e.context.newPage();
 await reused.goto(href);
 await reused.getByRole('heading',{name:'Platform account question',exact:true}).waitFor();
 await reused.close();
 await page.evaluate(()=>{window.denyTicketClipboard=true;});
 await copy.press('Enter');
 // A URL input may expose a different role across engines; verify the actual labeled control.
 const field=page.getByLabel('Ticket link',{exact:true});
 await field.waitFor();
 assert.equal(await field.inputValue(),href);
 assert.equal(await field.evaluate(el=>document.activeElement===el),true);
 assert.match(await page.locator('#ticket-link-status').textContent(),/Inbox access is still required/);
 assert.equal(await reply.inputValue(),'Private unsent reply to preserve');
 e.sql('DELETE FROM user_roles WHERE user_id=3;UPDATE platform_owner SET user_id=4');
 await page.getByRole('button',{name:'Filter tickets',exact:true}).click();
 await copy.waitFor({state:'hidden'});
 assert.equal(await page.locator('#ticket-link-address').inputValue(),'');
 assert.equal(await page.locator('#ticket-link-status').textContent(),'');
});

test('staff downloads only customer-visible text and access revocation blocks the real export API',{timeout:60000},async t=>{
 const e=await environment(t,{width:320});const page=await e.context.newPage();
 e.sql("INSERT INTO support_messages(workspace_id,conversation_id,author_kind,author_id,client_id,visibility,body,created_at) VALUES(3,"+e.ids.native+",'agent',3,'fixture-public-reply','public','Public staff reply.',1710000000),(3,"+e.ids.native+",'agent',3,'fixture-private-note','internal','PRIVATE NATIVE STAFF NOTE',1710000001);");
 await page.goto(e.origin+'/admin/support?workspace=3&ticket='+e.ids.native);
 await page.getByRole('heading',{name:'Platform account question',exact:true}).waitFor();
 const button=page.getByRole('button',{name:'Download customer conversation',exact:true});await button.waitFor();
 await page.getByLabel('Reply',{exact:true}).fill('Unsent private draft');
 const before=e.state();
 const [download]=await Promise.all([page.waitForEvent('download'),button.press('Enter')]);
 assert.equal(download.suggestedFilename(),'support-ticket-'+e.ids.native+'.txt');
 const content=readFileSync(await download.path(),'utf8');
 assert.match(content,/Platform account question/);assert.match(content,/A SiteCritter requester needs help/);assert.match(content,/Public staff reply/);
 assert.doesNotMatch(content,/PRIVATE NATIVE STAFF NOTE|Unsent private draft|Private client body/);
 assert.equal(await page.getByLabel('Reply',{exact:true}).inputValue(),'Unsent private draft');
 assert.deepEqual(e.state(),before);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 const headers={'X-SiteCritter-Support-Surface':'admin-panel'};
 const inbox=await page.request.get(e.origin+'/support-api.php?action=inbox&workspace=3',{headers});
 const {csrf}=await inbox.json();
 const guarded={...headers,Origin:e.origin,'X-CSRF-Token':csrf,'X-Support-User':'3'};
 const unsigned=await page.request.get(e.origin+'/support-api.php?action=public-transcript&workspace=3&conversation='+e.ids.native,{headers});
 assert.equal(unsigned.status(),405);
 const foreign=await page.request.post(e.origin+'/support-api.php',{headers:guarded,data:{action:'public-transcript',workspace:3,conversation:e.ids.client}});
 assert.equal(foreign.status(),404);
 assert.doesNotMatch(await foreign.text(),/Private client body/);
 e.sql('UPDATE support_members SET active=0 WHERE user_id=3');
 const denied=await page.request.post(e.origin+'/support-api.php',{headers:guarded,data:{action:'public-transcript',workspace:3,conversation:e.ids.native}});
 assert.equal(denied.status(),403);
 assert.doesNotMatch(await denied.text(),/Public staff reply/);
});
