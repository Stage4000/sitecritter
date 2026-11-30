const $=id=>document.getElementById(id);
let workspace=0,csrf='',conversation=0,version=0,cursor=0,busy=false,timer,epoch=0,notify=false,quiet=false,known=new Map(),booted=false,pending=null,activeUser=0,rendered=new Set();
let ticketDirty=false,ticketConflict=false,editVersion=0;
let notificationProblem=false;
const state=(text,error=false)=>{$('status').textContent=text;$('status').dataset.error=String(error)};
async function api(action,data={},get=false){
 if(navigator.onLine===false)throw Error('You are offline. Reconnect before sending or loading support updates.');
 const payload={action,workspace,...data};
 const options={credentials:'same-origin',cache:'no-store'};
 let url='/support-api.php';
 if(get)url+='?'+new URLSearchParams(payload);
 else Object.assign(options,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify(payload)});
 const response=await fetch(url,options);const result=await response.json();
 if(!response.ok){
 if(response.status===401||response.status===403){
  epoch++;conversation=0;cursor=0;pending=null;notify=false;known.clear();rendered.clear();booted=false;
  ticketDirty=false;ticketConflict=false;notificationProblem=false;editVersion=0;$('refresh-ticket').hidden=true;
  $('inbox').replaceChildren();$('messages').replaceChildren();$('body').value='';$('subject').textContent=response.status===401?'Sign in to continue':'Support access unavailable';
  $('workspace').replaceChildren(option('','Choose a support workspace'));$('assigned').replaceChildren(option('','Unassigned'));
 }
 const error=Error(result.error||'Support unavailable');error.status=response.status;throw error;
 }return result;
}
function node(tag,text,cls){const n=document.createElement(tag);n.textContent=text;if(cls)n.className=cls;return n}
function option(value,text){const n=node('option',text);n.value=String(value);return n}
function choices(id,rows,empty,force=false){
 const select=$(id),selected=select.value;
 if(!force&&document.activeElement===select)return;
 select.replaceChildren(option('',empty),...rows.map(row=>option(row.id,row.name)));
 select.value=selected;
}
async function loadInbox(){
 const generation=epoch,result=await api('inbox',{},true);
 if(generation!==epoch)return;
 const changedUser=activeUser&&activeUser!==Number(result.user_id);
 if(changedUser){
 epoch++;conversation=0;cursor=0;pending=null;known.clear();rendered.clear();booted=false;notify=false;
  ticketDirty=false;ticketConflict=false;notificationProblem=false;editVersion=0;$('refresh-ticket').hidden=true;
 $('messages').replaceChildren();$('body').value='';$('subject').textContent='Select a ticket';
 }
 activeUser=Number(result.user_id);
 choices('workspace',result.workspaces,'Choose a support workspace',changedUser);if(changedUser)$('workspace').value=String(workspace);
 choices('assigned',result.agents,'Unassigned',changedUser);
 $('remember').disabled=result.remember_enabled!==true;
 $('remember').title=result.remember_enabled===true?'Use this only on a private device.':'Remembered support sessions are not available here.';
 csrf=result.csrf;const previousButtons=new Map([...$('inbox').children].map(button=>[button.dataset.ticketId,button])),buttons=[];
 for(const ticket of result.tickets){
  const key=String(ticket.id),button=previousButtons.get(key)||node('button','');
  button.textContent=ticket.subject+' · '+ticket.status+' · '+ticket.unread+' unread';
  button.dataset.ticketId=key;button.type='button';button.onclick=()=>openTicket(ticket.id);buttons.push(button);
  const previous=known.get(ticket.id);
  if(booted&&!quiet&&notify&&Number(ticket.unread)>Number(previous??0)&&Notification.permission==='granted'){
   // No message body, requester name or subject on the lock screen.
   try{
    const n=new Notification('SiteCritter support',{body:'Your support inbox has new activity.',tag:'sc-support-'+workspace+'-'+ticket.id});
    n.onclick=()=>{window.focus();openTicket(ticket.id);n.close()};
   }catch{notify=false;notificationProblem=true}
  }
  known.set(ticket.id,ticket.unread);
 }
 booted=true;
 // Insert new tickets without replacing a focused existing control. Skipping
 // the whole list while focused would hide incoming tickets indefinitely.
 for(let index=0;index<buttons.length;index++){
  const current=$('inbox').children[index];if(current!==buttons[index])$('inbox').insertBefore(buttons[index],current||null);
 }
 for(const old of [...$('inbox').children])if(!buttons.includes(old)){
  const focused=old===document.activeElement;old.remove();if(focused)buttons[0]?.focus();
 }
 if(ticketConflict)state('Ticket changed. Reload ticket settings before trying again. Your reply draft is kept.',true);
 else if(ticketDirty)state('Ticket settings have unsaved changes. Update or reload them.');
 else if(notificationProblem)state('Browser notifications are unavailable. The inbox is still connected.');
 else state('Connected. Messages are saved on the server.');
}
async function openTicket(id){
 if(pending){state('Resolve the uncertain reply before switching tickets, or reload to abandon it.',true);return}
 if(Number(id)===conversation){try{await loadHistory()}catch(error){state(error.message,true)};return}
 if(!canLeave())return;
 conversation=Number(id);cursor=0;version=0;ticketDirty=false;ticketConflict=false;editVersion=0;$('refresh-ticket').hidden=true;rendered.clear();$('messages').replaceChildren();$('internal').checked=false;epoch++;
 try{await loadHistory()}catch(e){state(e.message,true)}; // No implicit read acknowledgement until content is actually shown.
}
async function loadHistory(){
 if(!conversation)return;
 const generation=epoch,id=conversation,result=await api('history',{conversation:id,after:cursor},true);
 if(generation!==epoch||conversation!==id||Number(result.ticket.version)<version)return;
 $('subject').textContent=result.ticket.subject;version=Number(result.ticket.version);
 if(!ticketDirty&&document.activeElement!==$('ticket-status'))$('ticket-status').value=result.ticket.status;
 if(!ticketDirty&&document.activeElement!==$('assigned'))$('assigned').value=result.ticket.assigned_user_id||'';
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
 e.preventDefault();
 if(!canLeave()){$('workspace').value=workspace?String(workspace):'';return}
 clearInterval(timer);epoch++;conversation=0;cursor=0;known.clear();booted=false;pending=null;
 ticketDirty=false;ticketConflict=false;editVersion=0;$('refresh-ticket').hidden=true;
 $('inbox').replaceChildren();$('messages').replaceChildren();$('body').value='';$('internal').checked=false;$('subject').textContent='Select a ticket';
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
 try{await api('update',{conversation,version:ticketDirty?editVersion:version,status:$('ticket-status').value,assigned:$('assigned').value?Number($('assigned').value):null});ticketDirty=false;ticketConflict=false;editVersion=0;$('refresh-ticket').hidden=true;await poll()}
 catch(error){
  if(error.status===409){ticketConflict=true;$('refresh-ticket').hidden=false;state('Ticket changed. Reload ticket settings before trying again. Your reply draft is kept.',true)}
  else state(error.message,true);
  await loadHistory();
 }
};
for(const id of ['ticket-status','assigned'])$(id).onchange=()=>{if(!ticketDirty)editVersion=version;ticketDirty=true;$('refresh-ticket').hidden=false};
$('refresh-ticket').onclick=async()=>{
 ticketDirty=false;ticketConflict=false;editVersion=0;
 try{await loadHistory();$('refresh-ticket').hidden=true;state('Ticket settings reloaded. Your reply draft is kept.')}catch(error){state(error.message,true)}
};
function canLeave(){
 if(pending){state('Resolve the uncertain reply before switching, or reload to abandon it.',true);return false}
 if($('body').value.trim()){state('Send or clear your reply draft before switching tickets or workspaces.',true);return false}
 if(ticketDirty){state('Update or reload your ticket settings before switching tickets or workspaces.',true);return false}
 return true;
}
$('remember').onclick=async()=>{
 if(!confirm('Remember support access on this private device for up to 30 days, with a 7-day idle limit?'))return;
 try{await api('remember');state('Device remembered. You can revoke it with Forget device.')}catch(e){state(e.message,true)}
};
$('forget').onclick=async()=>{try{await api('logout-device');state('Persistent device revoked. Sign out of SiteCritter separately to end its platform session.')}catch(e){state(e.message,true)}};
$('notify').onclick=async()=>{
 if(!('Notification'in window)){state('Notifications are unavailable. Use the inbox.');return}
 let permission;
 try{permission=await Notification.requestPermission()}catch{notificationProblem=true;notify=false;state('Browser notifications are unavailable. Use the inbox.');return}
 notify=permission==='granted';notificationProblem=false;
 state(notify?'Foreground notifications enabled for this window.':'Notifications disabled. The inbox remains available.');
};
$('quiet').onclick=()=>{quiet=!quiet;$('quiet').setAttribute('aria-pressed',String(quiet))};
document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible')poll()});
const initial=new URL(location.href).searchParams.get('workspace');
if(initial&&/^[0-9]+$/.test(initial))workspace=Number(initial);
(async()=>{
 try{
  const result=await api('workspaces',{},true);choices('workspace',result.workspaces,'Choose a support workspace');
  activeUser=Number(result.user_id);csrf=result.csrf;
  if(initial&&result.workspaces.some(row=>String(row.id)===initial)){
   $('workspace').value=initial;$('workspace-form').requestSubmit();
  }else{
   if(!result.workspaces.length)$('subject').textContent='Support access unavailable';
   state(result.workspaces.length?'Choose a support workspace.':'No support workspace is available for this account.');
  }
 }catch(error){state(error.message,true)}
})();
if('serviceWorker'in navigator)navigator.serviceWorker.register('sw.js').catch(()=>{});
