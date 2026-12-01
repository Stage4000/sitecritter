const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
class Element {
 constructor(tag='div'){this.tag=tag;this.children=[];this.dataset={};this.value='';this.textContent='';this.checked=false}
 append(...nodes){this.children.push(...nodes)}
 replaceChildren(...nodes){this.children=nodes}
 contains(){return false}
 setAttribute(){}
}
const nodes=new Map(),get=id=>{if(!nodes.has(id))nodes.set(id,new Element());return nodes.get(id)};
let next={ticket:{subject:'Ticket',version:1,status:'open'},messages:[{id:1,body:'<img onerror=alert(1)>',author_kind:'visitor',visibility:'public'}],cursor:1};
const context=vm.createContext({
 document:{getElementById:get,createElement:tag=>new Element(tag),createDocumentFragment:()=>new Element(),activeElement:null,visibilityState:'hidden',addEventListener(){}},
 fetch:async()=>({ok:true,status:200,json:async()=>next}),URL,URLSearchParams,location:{href:'https://support.example/support/'},
 history:{replaceState(){}},navigator:{},setInterval:()=>1,clearInterval(){},crypto:{randomUUID:()=> 'operation-id-001'},confirm:()=>true,
 window:{focus(){},addEventListener(){}},console
});
const source=fs.readFileSync(path.join(__dirname,'../../public/support/inbox.js'),'utf8');
vm.runInContext(source+'\nglobalThis.hooks={loadHistory,api,openTicket,select(){workspace=1;conversation=1},snapshot(){return {conversation,cursor,pending,version}},pending(){pending={draft:{body:"uncertain"},client_id:"same-id-000001"}}};',context);
(async()=>{
 const h=context.hooks;h.select();
 await h.loadHistory();assert.equal(get('messages').children.length,1);
 const row=get('messages').children[0];assert.equal(row.children[1].textContent,'<img onerror=alert(1)>');
 await h.loadHistory();assert.equal(get('messages').children.length,1,'poll responses deduplicated');
 next={...next,ticket:{...next.ticket,version:2},messages:[{id:2,body:'new',author_kind:'agent',visibility:'public'}],cursor:2};
 await h.loadHistory();assert.equal(h.snapshot().cursor,2);
 next={...next,ticket:{...next.ticket,version:1},messages:[],cursor:1};
 await h.loadHistory();assert.equal(h.snapshot().cursor,2,'stale response cannot rewind history');
 assert.equal(h.snapshot().version,2,'stale response cannot overwrite ticket state');
 h.pending();await h.openTicket(9);assert.equal(h.snapshot().conversation,1,'uncertain reply blocks accidental ticket switch');
 context.fetch=async()=>({ok:false,status:403,json:async()=>({error:'Access denied'})});
 await assert.rejects(h.api('history'),/Access denied/);
 assert.equal(get('messages').children.length,0,'authorization loss clears private view');
 assert.equal(h.snapshot().conversation,0);assert.equal(h.snapshot().pending,null);
 console.log('PASS: support UI text safety, poll deduplication, stale-response protection, uncertain-send preservation and authorization-loss clearing.');
})().catch(e=>{console.error(e);process.exitCode=1});
