const $=id=>document.getElementById(id),site=new URL(location.href).searchParams.get('site'),storageKey='sc-support:'+site;
const say=(s,error=false)=>{$('status').textContent=s;$('status').dataset.error=String(error)};
const hex=()=>Array.from(crypto.getRandomValues(new Uint8Array(32)),n=>n.toString(16).padStart(2,'0')).join('');
let saved=null,pending=null,cursor=0,busy=false,storage=true,generation=0,rendered=new Set();
try{const raw=localStorage.getItem(storageKey);saved=raw?JSON.parse(raw):null}catch{storage=false}
if(saved&&(!saved.capability||!saved.creationId||saved.expires<Date.now()))saved=null;
function persist(){
 try{localStorage.setItem(storageKey,JSON.stringify(saved))}catch{storage=false}
}
async function api(action,extra={}){
 if(navigator.onLine===false)throw Error('You are offline. Reconnect, then retry your unchanged message.');
 const r=await fetch('/support-api.php',{method:'POST',credentials:'omit',cache:'no-store',headers:{'Content-Type':'application/json'},
  body:JSON.stringify({action,site,capability:saved.capability,workspace:saved.workspace,conversation:saved.conversation,...extra})});
 const value=await r.json();if(!r.ok)throw Error(value.error||'Support unavailable');return value;
}
async function refresh(){
 if(!saved?.conversation||busy)return;busy=true;const g=generation;
 try{
  const h=await api('visitor-history',{after:cursor});if(g!==generation)return;
  for(const m of h.messages){if(rendered.has(String(m.id)))continue;rendered.add(String(m.id));const p=document.createElement('p');p.className='message';p.textContent=(m.author_kind==='agent'?'Support: ':'You: ')+m.body;$('messages').append(p)}
  cursor=Math.max(cursor,Number(h.cursor));
 }catch(e){say(e.message,true)}finally{busy=false}
}
$('message-form').onsubmit=async e=>{
 e.preventDefault();const body=$('body').value,subject=$('subject').value;
 const draft={body,subject};
 if(pending&&JSON.stringify(pending.draft)!==JSON.stringify(draft)){say('Retry the unchanged message before composing another.',true);return}
 if(!saved){saved={capability:hex(),creationId:crypto.randomUUID(),expires:Date.now()+86400000};persist()}
 pending??={draft,id:saved.conversation?crypto.randomUUID():saved.creationId};e.submitter.disabled=true;
 try{
  if(!saved.conversation){
   const c=await api('start',{subject,body,client_id:pending.id});
   saved.conversation=Number(c.id);saved.workspace=Number(c.workspace_id);persist();$('subject-label').hidden=true;$('subject').required=false;
  }else await api('visitor-send',{body,client_id:pending.id});
  pending=null;$('body').value='';say(storage?'Message saved. You can return using this browser.':'Message saved. Browser storage is unavailable; keep this page open to retain access.');
  await refresh();
 }catch(error){say(error.message+' Your message remains here. Retry keeps its original ID.',true)}
 finally{e.submitter.disabled=false}
};
$('new').onclick=()=>{
 if(!confirm('Start a different conversation? This browser will stop retaining access to this one.'))return;
 generation++;saved=null;pending=null;cursor=0;rendered.clear();try{localStorage.removeItem(storageKey)}catch{}
 $('messages').replaceChildren();$('subject-label').hidden=false;$('subject').required=true;
 say('Ready for a new conversation.');
};
if(saved?.conversation){$('subject-label').hidden=true;$('subject').required=false;refresh()}
setInterval(refresh,5000);
