const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
// Synthetic DOM and transport; actual support modules. Not browser or server acceptance.
class Element {
 constructor(tag='div'){this.tag=tag;this.children=[];this.dataset={};this.value='';this.textContent='';this.checked=false;}
 get options(){return this.children;}
 append(...nodes){this.children.push(...nodes);}
 replaceChildren(...nodes){this.children=nodes;}
 contains(n){return this.children.includes(n);}
 setAttribute(){}
 addEventListener(){}
 focus(){}
 querySelector(tag){let child=this.children.find(n=>n instanceof Element&&n.tag===tag);if(!child){child=new Element(tag);this.append(child)}return child;}
}
const nodes=new Map(),get=id=>{
 if(['support-batch','notification-unread-fallback'].includes(id))return null;
 if(!nodes.has(id))nodes.set(id,new Element());return nodes.get(id);
};
const workspaces=[{id:1,name:'Fixture A'},{id:2,name:'Fixture B'}];
const identity={user_id:7,csrf:'fixture-csrf',persistent:false,workspaces,legacy_workspace_setup:true};
const ticket=(id,version=1)=>({id,subject:'Fixture ticket',version,status:'open',assigned_user_id:null});
const message=(id,body,kind='visitor')=>({id,body,author_kind:kind,visibility:'public'});
const markup='<img onerror=alert(1)>';
let history={ticket:ticket(11),messages:[message(1,markup)],cursor:1};
let sends=[],receipt=null,failSend=false,deny=false,nextHistory=null,uuid=0;
const response=(body,status=200)=>({ok:status>=200&&status<300,status,json:async()=>body});
const fetch=async(url,options)=>{
 const data=options.method==='POST'?JSON.parse(options.body):Object.fromEntries(new URL(url,'https://support.example').searchParams);
 if(data.action==='workspaces')return response(identity);
 if(data.action==='inbox')return response({...identity,tickets:[],agents:[{id:7,name:'Fixture agent'}]});
 if(data.action==='history'){
  if(nextHistory){const pending=nextHistory;nextHistory=null;return pending;}
  if(deny)return response({error:'Access denied'},403);
  return response(history);
 }
 if(data.action==='send'){
  sends.push(data);receipt??=data.client_id;
  assert.equal(data.client_id,receipt,'explicit retry must reuse its operation ID');
  if(failSend)throw Error('Synthetic receipt lost');
  return response({ok:true});
 }
 throw Error('Unexpected fixture request: '+data.action);
};
const storage=new Map();
const context=vm.createContext({
 document:{getElementById:get,querySelector:()=>null,createElement:tag=>new Element(tag),activeElement:null,visibilityState:'hidden',addEventListener(){}},
 fetch,URL,URLSearchParams,TextEncoder,location:{href:'https://support.example/support/'},history:{replaceState(){}},
 navigator:{onLine:true},setInterval:()=>1,clearInterval(){},crypto:{randomUUID:()=> 'fixture-operation-'+(++uuid)},confirm:()=>true,
 sessionStorage:{getItem:k=>storage.get(k)??null,setItem:(k,v)=>storage.set(k,v),removeItem:k=>storage.delete(k)},
 window:{focus(){},addEventListener(){},removeEventListener(){},clearTimeout(){}},console
});
const dir=path.resolve(__dirname,'../../public/support');
const modules=new Map(),moduleFor=(file,suffix='')=>{
 if(!modules.has(file))modules.set(file,new vm.SourceTextModule(fs.readFileSync(file,'utf8')+suffix,{context,identifier:file}));
 return modules.get(file);
};
const event=()=>({preventDefault(){},submitter:get('reply').querySelector('button')});
async function select(id){get('workspace').value=String(id);await get('workspace-form').onsubmit(event());}
(async()=>{
 const root=moduleFor(path.join(dir,'inbox.js'),'\nglobalThis.hooks={loadHistory,openTicket,poll,snapshot(){return {workspace,conversation,cursor,pending,version}}};');
 await root.link((specifier,importer)=>{
  const file=path.resolve(path.dirname(importer.identifier),specifier.split('?')[0]);
  assert.equal(path.dirname(file),dir,'fixture imports only actual support modules');
  return moduleFor(file);
 });
 await root.evaluate();
 await new Promise(resolve=>setImmediate(resolve));
 assert.equal(get('status').textContent,'Choose a support workspace.');
 const h=context.hooks;await select(1);await h.openTicket(11);
 assert.equal(get('messages').children.length,1);
 assert.equal(get('messages').children[0].children[1].textContent,markup);
 await h.loadHistory();assert.equal(get('messages').children.length,1,'poll responses deduplicated');
 history={ticket:ticket(11,2),messages:[message(2,'new','agent')],cursor:2};
 await h.loadHistory();assert.equal(h.snapshot().cursor,2);
 history={ticket:ticket(11,1),messages:[],cursor:1};
 await h.loadHistory();assert.equal(h.snapshot().cursor,2,'stale response cannot rewind history');
 assert.equal(h.snapshot().version,2,'stale response cannot overwrite ticket state');
 get('body').value='Unconfirmed fixture reply';failSend=true;
 await get('reply').onsubmit(event());assert.equal(sends.length,1);
 assert.equal(get('body').value,'Unconfirmed fixture reply');assert.equal(h.snapshot().pending.client_id,receipt);
 await h.poll();assert.equal(sends.length,1,'polling never resends an uncertain reply');
 await h.openTicket(12);assert.equal(h.snapshot().conversation,11,'uncertain reply blocks ticket switch');
 await select(2);assert.equal(h.snapshot().workspace,1,'uncertain reply blocks workspace switch');
 get('body').value='Edited fixture reply';await get('reply').onsubmit(event());
 assert.equal(sends.length,1,'changed draft cannot reuse a pending operation');
 get('restore-reply').onclick();assert.equal(get('body').value,'Unconfirmed fixture reply');
 failSend=false;history={ticket:ticket(11,3),messages:[message(3,'Unconfirmed fixture reply','agent')],cursor:3};
 await get('reply').onsubmit(event());assert.equal(sends.length,2);assert.equal(h.snapshot().pending,null);assert.equal(get('body').value,'');
 let finish;nextHistory=new Promise(resolve=>{finish=resolve});
 const oldPoll=h.loadHistory();await select(2);
 history={ticket:ticket(21),messages:[message(1,'Workspace B only')],cursor:1};await h.openTicket(21);
 finish(response({ticket:ticket(11,4),messages:[message(4,'Old workspace only')],cursor:4}));await oldPoll;
 assert.equal(h.snapshot().workspace,2);assert.equal(h.snapshot().conversation,21);
 assert.equal(get('messages').children.length,1);assert.equal(get('messages').children[0].children[1].textContent,'Workspace B only');
 // A late authorization failure belongs to its old selection, not the current view.
 let finishDenied;nextHistory=new Promise(resolve=>{finishDenied=resolve});
 const deniedOld=h.loadHistory();
 await select(1);
 history={ticket:ticket(11),messages:[message(1,'Return to workspace A')],cursor:1};
 await h.openTicket(11);
 finishDenied(response({error:'Old workspace denied'},403));
 await assert.rejects(deniedOld,/Old workspace denied/);
 assert.equal(h.snapshot().workspace,1);assert.equal(h.snapshot().conversation,11);
 assert.equal(get('messages').children[0].children[1].textContent,'Return to workspace A');
 deny=true;await assert.rejects(h.loadHistory(),/Access denied/);
 assert.equal(get('messages').children.length,0,'authorization loss clears private view');
 assert.equal(get('body').value,'');assert.equal(h.snapshot().conversation,0);assert.equal(h.snapshot().pending,null);
 console.log('PASS: actual support modules, ticket polling, explicit same-ID retry, workspace switching and authorization-loss clearing (synthetic DOM/transport only).');
})().catch(error=>{console.error(error);process.exitCode=1});
