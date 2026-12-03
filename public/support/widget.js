const $=id=>document.getElementById(id),site=new URL(location.href).searchParams.get('site'),storageKey='sc-support:'+site,retryKey='sc-support-recovery:'+site;
const embedded=window.parent!==window,parentOrigin=document.body.dataset.parentOrigin;
let embedVisible=true;
const notifyParent=type=>{if(embedded)window.parent.postMessage({type,site},parentOrigin)};
if(embedded){
 $('close-embed').hidden=false;$('close-embed').onclick=()=>notifyParent('sitecritter-support-close');
 window.addEventListener('keydown',e=>{if(e.key==='Escape'){e.preventDefault();notifyParent('sitecritter-support-close')}});
 window.addEventListener('message',e=>{
  const d=e.data;if(e.source!==window.parent||e.origin!==parentOrigin||!d||typeof d!=='object'||Array.isArray(d)||d.type!=='sitecritter-support-visibility'||d.site!==site||typeof d.open!=='boolean')return;
  embedVisible=d.open;if(embedVisible)refresh();
 });
}
let noticeRevision=0,historyNotice=null;
const say=(s,error=false)=>{noticeRevision++;historyNotice=null;$('status').textContent=s;$('status').dataset.error=String(error)};
const hex=bytes=>Array.from(bytes,n=>n.toString(16).padStart(2,'0')).join(''),secret=()=>hex(crypto.getRandomValues(new Uint8Array(32)));
const bytes=s=>{if(typeof s!=='string'||s.length%2||!s.match(/^[a-f0-9]+$/))throw Error('Recovery retry data is unavailable.');return Uint8Array.from(s.match(/../g),n=>parseInt(n,16))};
const sha=async s=>hex(new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(s))));
let saved=null,pending=null,cursor=0,busy=false,storage=true,generation=0,rendered=new Set(),kit=null,kitConfirmed=false,kitReplacement=false;
try{const raw=localStorage.getItem(storageKey);saved=raw?JSON.parse(raw):null}catch{storage=false}
if(saved&&(!/^[a-f0-9]{64}$/.test(saved.capability)||!/^[A-Za-z0-9_-]{16,64}$/.test(saved.creationId)||saved.expires<=Date.now())){saved=null;try{localStorage.removeItem(storageKey)}catch{}}
function persist(){try{localStorage.setItem(storageKey,JSON.stringify(saved))}catch{storage=false}}
function ensureSaved(){if(!saved){saved={capability:secret(),creationId:crypto.randomUUID(),expires:Date.now()+86400000};persist()}}
async function api(action,extra={}){
 if(navigator.onLine===false)throw Error('You are offline. Reconnect, then retry your unchanged message.');
 const r=await fetch('/support-api.php',{method:'POST',credentials:'omit',cache:'no-store',headers:{'Content-Type':'application/json'},
  body:JSON.stringify({action,site,capability:saved?.capability||'',workspace:saved?.workspace||0,conversation:saved?.conversation||0,...extra})});
 const value=await r.json();if(!r.ok){const e=Error(value.error||'Support unavailable');e.status=r.status;throw e}return value;
}
function clearConversationIndicators(){
 $('visitor-ticket-state').textContent='';$('visitor-ticket-state').hidden=true;
 $('conversation-topic').textContent='';$('conversation-topic').hidden=true;
}
function clearConversationContext(){
 $('subject').value='';$('body').value='';$('message-form').querySelector('button').disabled=false;
 clearConversationIndicators();
}
function showConversationTopic(value){
 const target=$('conversation-topic'),text=typeof value==='string'&&value.trim()?'Topic: '+value:'';
 if(target.textContent!==text)target.textContent=text;target.hidden=!text;
}
function showTicketState(value){
 const labels={
  open:'Last recorded ticket status: Open. Your conversation is saved here.',
  pending:'Last recorded ticket status: Pending. Support has marked this conversation as waiting for a next step.',
  resolved:'Last recorded ticket status: Resolved. If you need more help, send another message here. A saved message reopens this ticket.'
 };
 const text=['open','pending','resolved'].includes(value)?labels[value]:'Last recorded ticket status: Not available.';
 const target=$('visitor-ticket-state');if(target.textContent!==text)target.textContent=text;target.hidden=false;
}
function messageTime(value){
 if(!['number','string'].includes(typeof value))return null;
 const seconds=Number(value);if(!Number.isSafeInteger(seconds)||seconds<=0)return null;
 const date=new Date(seconds*1000);if(!Number.isFinite(date.getTime()))return null;
 const label=new Intl.DateTimeFormat(undefined,{year:'numeric',month:'short',day:'numeric',hour:'2-digit',minute:'2-digit',timeZoneName:'short'}).format(date);
 const time=document.createElement('time');time.className='meta';time.textContent='Saved '+label;time.dateTime=date.toISOString();time.title='Saved '+date.toISOString();return time;
}
async function refresh(){
 if(!saved?.conversation||busy||!embedVisible)return;busy=true;const g=generation,revision=noticeRevision;
 try{
  const h=await api('visitor-history',{after:cursor});if(g!==generation)return;
  showConversationTopic(h.ticket?.subject);
  showTicketState(h.ticket?.status);
  for(const m of h.messages){if(rendered.has(String(m.id)))continue;rendered.add(String(m.id));const p=document.createElement('p');p.className='message';const text=document.createElement('span');text.textContent=(m.author_kind==='agent'?'Support: ':'You: ')+m.body;p.append(text);const time=messageTime(m.created_at);if(time)p.append(document.createElement('br'),time);$('messages').append(p)}
  cursor=Math.max(cursor,Number(h.cursor));
  const notice=historyNotice;historyNotice=null;
  if(notice?.generation===g&&$('status').textContent===notice.text&&$('status').dataset.error==='true'){
   say(pending?'Connected. Your last message still awaits confirmation. Use Send message with the original text to retry. Polling does not send messages.':'Connected. Your saved conversation is available.',pending!==null);
  }
 }catch(e){
  if(g===generation&&noticeRevision===revision&&($('status').dataset.error!=='true'||historyNotice?.generation===g)){
   say(e.message,true);historyNotice={text:e.message,generation:g};
  }
 }finally{busy=false}
}
$('message-form').onsubmit=async e=>{
 e.preventDefault();const body=$('body').value,subject=$('subject').value,draft={body,subject};
 if(!body.trim()||new TextEncoder().encode(body.trim()).length>12000){say('Enter a message of at most 12,000 UTF-8 bytes.',true);return}
 if(!saved?.conversation&&(!subject.trim()||new TextEncoder().encode(subject.trim()).length>160)){say('Enter a subject of at most 160 UTF-8 bytes.',true);return}
 if(pending&&JSON.stringify(pending.draft)!==JSON.stringify(draft)){say('Retry the unchanged message before composing another.',true);return}
 const retrying=pending!==null;
 ensureSaved();pending??={draft,id:saved.conversation?crypto.randomUUID():saved.creationId};
 const operation=pending,access=saved,sendGeneration=generation,button=e.submitter;
 const owns=()=>pending===operation&&saved===access&&generation===sendGeneration;
 button.disabled=true;
 try{
  if(!access.conversation){
   const c=await api('start',{subject,body,client_id:operation.id,recovery_hash:access.recoveryHash||''});
   if(!owns())return;
   access.conversation=Number(c.id);access.workspace=Number(c.workspace_id);access.expires=Number(c.access_expires)*1000;persist();$('subject-label').hidden=true;$('subject').required=false;
  }else await api('visitor-send',{body,client_id:operation.id});
  if(!owns())return;
  pending=null;if($('body').value===body)$('body').value='';say(storage?'Message saved. You can return using this browser.':'Message saved. Browser storage is unavailable; keep this page open to retain access.');await refresh();
 }catch(error){if(!owns())return;if(!retrying&&[400,422].includes(error.status))pending=null;say(error.message+' Your message remains here. Retry keeps its original ID.',true)}finally{
  if(generation===sendGeneration&&saved===access&&(pending===operation||pending===null))button.disabled=false;
 }
};
function hideKit(){kit=null;kitConfirmed=false;kitReplacement=false;if($('kit-panel')){$('kit-panel').hidden=true;$('recovery-kit').value=''}}
function showKit(value,confirmed,replacement){kit=value;kitConfirmed=confirmed;kitReplacement=replacement;$('kit-panel').hidden=false;$('recovery-kit').value=JSON.stringify(value);$('saved-kit').disabled=replacement&&!confirmed;$('recovery-details').open=true;}
function parseKit(text){
 let v;try{v=JSON.parse(text)}catch{throw Error('Paste the complete saved recovery code.')}
 if(!v||v.v!==1||v.site!==site||!/^[A-Za-z0-9_-]{16,64}$/.test(v.creation_id)||!/^[a-f0-9]{64}$/.test(v.proof))throw Error('This recovery code does not belong to this widget.');return v;
}
async function pendingRecovery(old){
 const fingerprint=await sha(old.proof),aad=new TextEncoder().encode(site+'\n'+old.creation_id);
 const key=await crypto.subtle.importKey('raw',bytes(old.proof),'AES-GCM',false,['encrypt','decrypt']);
 let envelope;try{envelope=JSON.parse(localStorage.getItem(retryKey)||'null')}catch{throw Error('Recovery retry storage is unavailable. No request was sent.')}
 if(envelope){
  if(envelope.fingerprint!==fingerprint||envelope.creation!==old.creation_id)throw Error('A different recovery is pending. Use its old code or explicitly discard the pending retry.');
  try{return JSON.parse(new TextDecoder().decode(await crypto.subtle.decrypt({name:'AES-GCM',iv:bytes(envelope.iv),additionalData:aad},key,bytes(envelope.cipher))))}catch{throw Error('Pending recovery could not be unlocked with this code.')}
 }
 const value={operation:crypto.randomUUID(),capability:secret(),proof:secret()},iv=crypto.getRandomValues(new Uint8Array(12));
 const cipher=await crypto.subtle.encrypt({name:'AES-GCM',iv,additionalData:aad},key,new TextEncoder().encode(JSON.stringify(value)));
 try{localStorage.setItem(retryKey,JSON.stringify({fingerprint,creation:old.creation_id,iv:hex(iv),cipher:hex(new Uint8Array(cipher))}))}catch{throw Error('Recovery retry storage is unavailable. No request was sent. Keep your saved code.')}
 return value;
}
if($('recover-form')){
 $('prepare-kit').onclick=async()=>{
  if(saved?.conversation||pending||saved?.recoveryHash){say('Recovery codes must be prepared before the first message. Keep your saved code, or start a different conversation.',true);return}
  ensureSaved();const proof=secret();saved.recoveryHash=await sha(proof);persist();showKit({v:1,site,creation_id:saved.creationId,proof},true,false);
  say('Save this private code separately before sending your first message. It is not kept in browser storage.');
 };
 $('save-kit').onclick=()=>{if(!kit)return;const url=URL.createObjectURL(new Blob([JSON.stringify(kit)],{type:'application/json'})),a=document.createElement('a');a.href=url;a.download='sitecritter-recovery.json';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000)};
 $('saved-kit').onclick=()=>{
  if(kitReplacement&&!kitConfirmed)return;
  if(kitReplacement){try{localStorage.removeItem(retryKey)}catch{say('Could not remove the encrypted retry. Keep your old code private and retry clearing it.',true);return}}
  hideKit();say('Keep your recovery code private and separately from this browser.');
 };
 $('discard-recovery').onclick=()=>{if(confirm('Recovery may already have replaced your old code. Keep the replacement code before discarding this local retry. Continue?')){try{localStorage.removeItem(retryKey);hideKit();say('Pending recovery retry discarded. Use a valid saved code for a new recovery.')}catch{say('Recovery retry storage is unavailable.',true)}}};
 $('recover-form').onsubmit=async e=>{
  e.preventDefault();if(pending||$('body').value.trim()){say('Send or clear your message draft before recovering a conversation.',true);return}
  const text=$('old-kit').value;$('old-kit').value='';e.submitter.disabled=true;
  try{
   const old=parseKit(text),keys=await pendingRecovery(old),replacement={v:1,site,creation_id:old.creation_id,proof:keys.proof};
   showKit(replacement,false,true);
   const ack=await api('recover',{creation_id:old.creation_id,proof:old.proof,operation_id:keys.operation,replacement_capability:keys.capability,replacement_proof:keys.proof});
   if(Number(ack.access_expires)*1000<=Date.now()){
    showKit(replacement,true,true);say('Recovery confirmed. Save the replacement recovery code, then use it to renew browser access.');return;
   }
   generation++;saved={capability:keys.capability,creationId:old.creation_id,conversation:Number(ack.conversation_id),workspace:Number(ack.workspace_id),expires:Number(ack.access_expires)*1000,recoveryHash:await sha(keys.proof)};persist();cursor=0;rendered.clear();$('messages').replaceChildren();$('subject').value='';clearConversationIndicators();$('subject-label').hidden=true;$('subject').required=false;
   showKit(replacement,true,true);say('Conversation recovered. Save the replacement recovery code; the previous code is now replaced.');await refresh();
  }catch(error){say(error.message+' Recovery was not confirmed. Keep your original code and encrypted retry; re-enter the same code to retry. A prepared replacement becomes valid only if recovery was saved.',true)}finally{e.submitter.disabled=false}
 };
}
$('new').onclick=()=>{
 const warning=pending?' A message awaiting confirmation may already be saved. Starting again abandons its retry.':'';
 if(!confirm('Start a different conversation? Your topic and message drafts will be cleared. This browser will stop retaining access to this one. Keep any saved recovery code separately.'+warning))return;
 clearConversationContext(); generation++;saved=null;pending=null;cursor=0;rendered.clear();try{localStorage.removeItem(storageKey)}catch{}
 hideKit();if($('old-kit'))$('old-kit').value='';$('messages').replaceChildren();$('subject-label').hidden=false;$('subject').required=true;say('Ready for a new conversation.');
};
if(saved?.conversation){$('subject-label').hidden=true;$('subject').required=false;refresh()}
window.addEventListener('pagehide',()=>{clearConversationContext();hideKit();if($('old-kit'))$('old-kit').value='';$('body').value='';$('messages').replaceChildren()});
window.addEventListener('pageshow',e=>{if(e.persisted)location.reload()});
setInterval(refresh,5000);
notifyParent('sitecritter-support-ready');
