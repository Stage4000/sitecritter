const $=id=>document.getElementById(id);
let workspace=0,csrf='',conversation=0,version=0,cursor=0,busy=false,timer,epoch=0,notify=false,quiet=false,known=new Map(),booted=false,pending=null,activeUser=0,rendered=new Set();
const state=(text,error=false)=>{$('status').textContent=text;$('status').dataset.error=String(error)};
async function api(action,data={},get=false){
 const payload={action,workspace,...data};
 const options={credentials:'same-origin',cache:'no-store'};
 let url='/support-api.php';
 if(get)url+='?'+new URLSearchParams(payload);
 else Object.assign(options,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify(payload)});
 const response=await fetch(url,options);const result=await response.json();
 if(!response.ok){
 if(response.status===401||response.status===403){
  epoch++;conversation=0;cursor=0;pending=null;notify=false;known.clear();rendered.clear();booted=false;
  $('inbox').replaceChildren();$('messages').replaceChildren();$('body').value='';$('subject').textContent='Sign in to continue';
 }
 throw Error(result.error||'Support unavailable');
 }return result;
}
function node(tag,text,cls){const n=document.createElement(tag);n.textContent=text;if(cls)n.className=cls;return n}
async function loadInbox(){
 const generation=epoch,result=await api('inbox',{},true);
 if(generation!==epoch)return;
 if(activeUser&&activeUser!==Number(result.user_id)){
 epoch++;conversation=0;cursor=0;pending=null;known.clear();rendered.clear();booted=false;notify=false;
 $('messages').replaceChildren();$('body').value='';$('subject').textContent='Select a ticket';
 }
 activeUser=Number(result.user_id);
 csrf=result.csrf;const fragment=document.createDocumentFragment();
 for(const ticket of result.tickets){
  const button=node('button',ticket.subject+' · '+ticket.status+' · '+ticket.unread+' unread');
  button.type='button';button.onclick=()=>openTicket(ticket.id);fragment.append(button);
  const previous=known.get(ticket.id);
  if(booted&&!quiet&&notify&&Number(ticket.unread)>Number(previous??0)&&Notification.permission==='granted'){
   // No message body, requester name or subject on the lock screen.
   const n=new Notification('SiteCritter support',{body:'Your support inbox has new activity.',tag:'sc-support-'+workspace+'-'+ticket.id});
   n.onclick=()=>{window.focus();openTicket(ticket.id);n.close()};
  }
  known.set(ticket.id,ticket.unread);
 }
 booted=true;
 // Keep a focused list control stable during polling.
 if(!$('inbox').contains(document.activeElement))$('inbox').replaceChildren(fragment);
 state('Connected. Messages are saved on the server.');
}
async function openTicket(id){
 if(pending){state('Resolve the uncertain reply before switching tickets, or reload to abandon it.',true);return}
 conversation=Number(id);cursor=0;version=0;rendered.clear();$('messages').replaceChildren();epoch++;
 try{await loadHistory()}catch(e){state(e.message,true)}; // No implicit read acknowledgement until content is actually shown.
}
async function loadHistory(){
 if(!conversation)return;
 const generation=epoch,id=conversation,result=await api('history',{conversation:id,after:cursor},true);
 if(generation!==epoch||conversation!==id||Number(result.ticket.version)<version)return;
 $('subject').textContent=result.ticket.subject;version=Number(result.ticket.version);
 if(document.activeElement!==$('ticket-status'))$('ticket-status').value=result.ticket.status;
 if(document.activeElement!==$('assigned'))$('assigned').value=result.ticket.assigned_user_id||'';
 for(const message of result.messages){
  if(rendered.has(String(message.id)))continue;rendered.add(String(message.id));
  const row=node('article','','message'+(message.visibility==='internal'?' internal':''));
  row.append(node('div',message.author_kind+(message.visibility==='internal'?' · Internal note':''),'meta'),node('div',message.body));
  $('messages').append(row);
 }
 cursor=Math.max(cursor,Number(result.cursor));
 if(cursor&&document.visibilityState==='visible')await api('read',{conversation:id,message:cursor});
}
async function poll(){
 if(busy)return;busy=true;
 try{await loadInbox();await loadHistory()}catch(e){state(e.message,true)}finally{busy=false}
}
$('workspace-form').onsubmit=async e=>{
 e.preventDefault();clearInterval(timer);epoch++;conversation=0;cursor=0;known.clear();booted=false;pending=null;
 workspace=Number($('workspace').value);if(!Number.isSafeInteger(workspace)||workspace<1)return;
 history.replaceState(null,'','?workspace='+workspace);
 await poll();timer=setInterval(poll,5000);
};
$('reply').onsubmit=async e=>{
 e.preventDefault();if(!conversation)return;
 // Keep operation identity across an ambiguous send. New input requires explicit retry/cancel.
 const draft={conversation,body:$('body').value,internal:$('internal').checked};
 if(pending&&JSON.stringify(pending.draft)!==JSON.stringify(draft)){state('Retry the unchanged message first, or reload to abandon the uncertain send.',true);return}
 pending??={draft,client_id:crypto.randomUUID()};
 const button=e.submitter;button.disabled=true;
 try{
  await api(draft.internal?'note':'send',{conversation:draft.conversation,body:draft.body,client_id:pending.client_id});
  pending=null;$('body').value='';await poll();
 }catch(error){state(error.message+' Your text is kept; Retry uses the same message ID.',true)}
 finally{button.disabled=false}
};
$('ticket-form').onsubmit=async e=>{
 e.preventDefault();if(!conversation)return;
 try{await api('update',{conversation,version,status:$('ticket-status').value,assigned:$('assigned').value?Number($('assigned').value):null});await poll()}
 catch(error){state(error.message,true);await loadHistory()}
};
$('remember').onclick=async()=>{
 if(!confirm('Remember support access on this private device for up to 30 days, with a 7-day idle limit?'))return;
 try{await api('remember');state('Device remembered. You can revoke it with Forget device.')}catch(e){state(e.message,true)}
};
$('forget').onclick=async()=>{try{await api('logout-device');state('Persistent device revoked. Sign out of SiteCritter separately to end its platform session.')}catch(e){state(e.message,true)}};
$('notify').onclick=async()=>{
 if(!('Notification'in window)){state('Notifications are unavailable. Use the inbox.');return}
 const permission=await Notification.requestPermission();notify=permission==='granted';
 state(notify?'Foreground notifications enabled for this window.':'Notifications disabled. The inbox remains available.');
};
$('quiet').onclick=()=>{quiet=!quiet;$('quiet').setAttribute('aria-pressed',String(quiet))};
document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible')poll()});
const initial=new URL(location.href).searchParams.get('workspace');
if(initial&&/^[0-9]+$/.test(initial)){$('workspace').value=initial;$('workspace-form').requestSubmit()}
else state('Sign in to SiteCritter, then open your support workspace.');
if('serviceWorker'in navigator)navigator.serviceWorker.register('sw.js').catch(()=>{});
