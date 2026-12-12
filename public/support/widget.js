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
const connectionNotice=$('connection-status');
let browserWasOffline=false;
function syncBrowserConnection(){
 const offline=navigator.onLine===false;
 if(connectionNotice){
  if(offline)connectionNotice.textContent='Your browser is offline. Keep this tab open to keep your draft, then reconnect to send it.';
  else if(browserWasOffline)connectionNotice.textContent='Your browser is back online. Use Send message when ready; nothing is sent automatically.';
 }
 browserWasOffline=offline;
}
window.addEventListener('offline',syncBrowserConnection);
window.addEventListener('online',syncBrowserConnection);
syncBrowserConnection();
const hex=bytes=>Array.from(bytes,n=>n.toString(16).padStart(2,'0')).join(''),secret=()=>hex(crypto.getRandomValues(new Uint8Array(32)));
const bytes=s=>{if(typeof s!=='string'||s.length%2||!s.match(/^[a-f0-9]+$/))throw Error('Recovery retry data is unavailable.');return Uint8Array.from(s.match(/../g),n=>parseInt(n,16))};
const sha=async s=>hex(new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(s))));
const draftKey='sc-support-prepared:'+site;
let saved=null,pending=null,cursor=0,busy=false,generation=0,rendered=new Set(),kit=null,kitConfirmed=false,kitReplacement=false;
let staleCreation=null,opening=null;
const validId=value=>typeof value==='string'&&/^[A-Za-z0-9_-]{16,64}$/.test(value);
const validHash=value=>typeof value==='string'&&/^[a-f0-9]{64}$/.test(value);
const legacyAccess=()=>{
 try{
  const prior=JSON.parse(localStorage.getItem(storageKey)||'null');
  if(prior&&validId(prior.creationId)&&validHash(prior.capability)&&prior.expires>Date.now())return {...prior,transport:'legacy'};
 }catch{}
 return null;
};
const discardLegacy=()=>{try{localStorage.removeItem(storageKey)}catch{}};
function persist(){
 try{
  if(!saved?.conversation&&validHash(saved?.recoveryHash))localStorage.setItem(draftKey,
   JSON.stringify({creationId:saved.creationId,recoveryHash:saved.recoveryHash}));
  else localStorage.removeItem(draftKey);
 }catch{}
}
function draftProof(creationId){
 try{
  const draft=JSON.parse(localStorage.getItem(draftKey)||'null');
  if(draft?.creationId===creationId&&validHash(draft.recoveryHash))return draft.recoveryHash;
 }catch{}
 return '';
}
async function callSupport(data,credentials){
 if(navigator.onLine===false)throw Error('You are offline. Reconnect, then retry your unchanged message.');
 const r=await fetch('/support-api.php',{method:'POST',credentials,cache:'no-store',
  headers:{'Content-Type':'application/json'},body:JSON.stringify({site,...data})});
 const value=await r.json();if(!r.ok){const e=Error(value.error||'Support unavailable');e.status=r.status;throw e}return value;
}
function cookieCall(action,extra={}){
 return callSupport({action,visitor_transport:'cookie-v1',...extra},'same-origin');
}
function cookieAccess(receipt){
 if(!validId(receipt?.creation_id))return null;
 const creationId=receipt.creation_id;
 if(receipt.state==='pending')return {transport:'cookie',creationId,recoveryHash:draftProof(creationId)};
 if(receipt.state==='active'&&Number.isSafeInteger(receipt.workspace_id)&&receipt.workspace_id>0
  &&Number.isSafeInteger(receipt.conversation_id)&&receipt.conversation_id>0&&Number.isSafeInteger(receipt.access_expires)
  &&receipt.access_expires*1000>Date.now()&&validHash(receipt.capability_hash)){
  return {transport:'cookie',creationId,workspace:receipt.workspace_id,conversation:receipt.conversation_id,
   expires:receipt.access_expires*1000,capabilityHash:receipt.capability_hash};
 }
 return null;
}
function sameLegacy(prior,access){
 return prior?.creationId===access?.creationId
  &&(!prior.conversation||(prior.conversation===access.conversation&&prior.workspace===access.workspace));
}
async function initializeAccess(){
 const prior=legacyAccess();
 let receipt;
 try{
  receipt=await cookieCall('visitor-cookie-status');
  const current=cookieAccess(receipt);
  if(current){
   saved=current;
   if(sameLegacy(prior,current)){
    if(!current.conversation&&validHash(prior.recoveryHash)){current.recoveryHash=prior.recoveryHash;persist()}
    discardLegacy();
   }
   return;
  }
  if(receipt?.state==='stale'&&validId(receipt.creation_id)){
   staleCreation=receipt.creation_id;
   say('This browser can no longer open that conversation. Use a saved recovery code or start a different conversation.',true);
   return;
  }
  if(prior&&receipt?.state==='unavailable'){
   await cookieCall('visitor-cookie-migrate',{creation_id:prior.creationId,capability:prior.capability});
   const confirmed=cookieAccess(await cookieCall('visitor-cookie-status'));
   if(sameLegacy(prior,confirmed)){
    saved=confirmed;
    if(!confirmed.conversation&&validHash(prior.recoveryHash)){confirmed.recoveryHash=prior.recoveryHash;persist()}
    discardLegacy();return;
   }
  }
 }catch{}
 if(prior)saved=prior;
 else if(receipt?.state==='unavailable')discardLegacy();
}
async function ensureSaved(){
 if(saved)return;
 if(staleCreation)throw Error('Use a saved recovery code or start a different conversation to clear expired access.');
 if(opening)return opening;
 opening=(async()=>{
  const existing=await cookieCall('visitor-cookie-status');
  const current=cookieAccess(existing);
  if(current){
   saved=current;
   if(current.conversation){
    $('subject-label').hidden=true;$('subject').required=false;syncFactors();
    throw Error('A saved conversation is available. Review it before sending this draft.');
   }
   return;
  }
  if(existing?.state==='stale'&&validId(existing.creation_id)){
   staleCreation=existing.creation_id;throw Error('Use a saved recovery code or start a different conversation to clear expired access.');
  }
  if(existing?.state!=='unavailable')throw Error('Browser access could not be confirmed.');
  const creationId=crypto.randomUUID();
  await cookieCall('visitor-cookie-init',{creation_id:creationId});
  const receipt=await cookieCall('visitor-cookie-status'),confirmed=cookieAccess(receipt);
  if(confirmed?.creationId===creationId){saved=confirmed;return}
  if(receipt?.state==='unavailable'){
   saved={transport:'memory',capability:secret(),creationId,expires:Date.now()+86400000};return;
  }
  throw Error('Browser conversation changed. Reopen support before continuing.');
 })();
 try{await opening}finally{opening=null}
}
function accessHash(access){return access.transport==='cookie'?Promise.resolve(access.capabilityHash):sha(access.capability)}
function api(action,extra={}){
 const fields={workspace:saved?.workspace||0,conversation:saved?.conversation||0,...extra};
 if(saved?.transport==='cookie')return cookieCall(action,{...fields,
  creation_id:saved.creationId,access_fingerprint:saved.capabilityHash||''});
 return callSupport({action,capability:saved?.capability||'',...fields},'omit');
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
  pending:'Last recorded ticket status: Pending. Support is waiting for a next step. If you have an update, a new saved reply moves this ticket back to Open.',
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
 if(!saved?.conversation||busy||!embedVisible||navigator.onLine===false)return;busy=true;const g=generation,revision=noticeRevision;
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
 e.preventDefault();
 await accessReady;
 if(saved?.conversation===undefined&&opening)return;
 if(factorBusy){say('Wait for the recovery request to finish before sending. Your draft stays here.',true);return}
 const body=$('body').value,subject=$('subject').value,draft={body,subject};
 if(!body.trim()||new TextEncoder().encode(body.trim()).length>12000){say('Enter a message of at most 12,000 UTF-8 bytes.',true);return}
 if(!saved?.conversation&&(!subject.trim()||new TextEncoder().encode(subject.trim()).length>160)){say('Enter a subject of at most 160 UTF-8 bytes.',true);return}
 if(navigator.onLine===false){syncBrowserConnection();return}
 if(pending&&JSON.stringify(pending.draft)!==JSON.stringify(draft)){say('Retry the unchanged message before composing another.',true);return}
 if(connectionNotice)connectionNotice.textContent='';
 const retrying=pending!==null;
 const button=e.submitter;
 if(button.disabled)return;
 button.disabled=true;
 try{await ensureSaved()}catch(error){button.disabled=false;say(error.message+' Your draft stays here.',true);if(saved?.conversation)refresh();return}
 pending??={draft,id:saved.conversation?crypto.randomUUID():saved.creationId};
 const operation=pending,access=saved,sendGeneration=generation;
 const owns=()=>pending===operation&&saved===access&&generation===sendGeneration;
 syncFactors();
 try{
  if(!access.conversation){
   const c=await api('start',{subject,body,client_id:operation.id,recovery_hash:access.recoveryHash||''});
   if(!owns())return;
   if(access.transport==='cookie'&&!validHash(c.capability_hash))throw Error('Browser access could not be confirmed.');
   access.conversation=Number(c.id);access.workspace=Number(c.workspace_id);access.expires=Number(c.access_expires)*1000;
   if(access.transport==='cookie')access.capabilityHash=c.capability_hash;
   persist();$('subject-label').hidden=true;$('subject').required=false;
  }else await api('visitor-send',{body,client_id:operation.id});
  if(!owns())return;
  pending=null;if($('body').value===body)$('body').value='';say(access.transport!=='memory'?'Message saved. You can return using this browser.':'Message saved. Browser storage is unavailable; keep this page open to retain access.');await refresh();
 }catch(error){if(!owns())return;if(!retrying&&[400,422].includes(error.status))pending=null;say(error.message+' Your message remains here. Retry keeps its original ID.',true)}finally{
  if(generation===sendGeneration&&saved===access&&(pending===operation||pending===null)){button.disabled=false;syncFactors()}
 }
};
function hideKit(){kit=null;kitConfirmed=false;kitReplacement=false;if($('kit-panel')){$('kit-panel').hidden=true;$('recovery-kit').value=''}syncFactors()}
function showKit(value,confirmed,replacement){kit=value;kitConfirmed=confirmed;kitReplacement=replacement;$('kit-panel').hidden=false;$('recovery-kit').value=JSON.stringify(value);$('saved-kit').disabled=replacement&&!confirmed;$('recovery-details').open=true;syncFactors();}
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
// Enrollment retains request identity, never the private proof, across a reload.
let enrollmentReceipt=null,enrollmentDamaged=false,enrollmentCandidate=null,enrollmentInfo=null,enrollmentDownloaded=false,factorBusy=false,factorDisabledSend=false,enrollmentOlderWarning=false;
const enrollmentKey='sc-support-enrollment:'+site;
function enrollmentPending(){return enrollmentReceipt!==null||enrollmentDamaged}
function olderRecoveryPending(){if(kit)return 'kit';try{return localStorage.getItem(retryKey)!==null?'retry':null}catch{return null}}
function enrollmentSay(text,error=false){if($('enrollment-status')){$('enrollment-status').textContent=text;$('enrollment-status').dataset.error=String(error)}}
function enrollmentExpiry(seconds){return Number.isSafeInteger(seconds)&&seconds>0?new Date(seconds*1000).toISOString().replace('T',' ').replace('Z',' UTC'):'the recorded deadline'}
function readEnrollment(){
 if(!$('enrollment-section'))return;
 let raw;
 try{raw=localStorage.getItem(enrollmentKey)}catch{enrollmentSay('Browser retry storage is unavailable. You can keep messaging; recovery-code activation requires working retry storage.',true);return}
 try{
  if(raw===null)return;const value=JSON.parse(raw);
  if(!value||value.v!==1||value.site!==site||!Number.isSafeInteger(value.conversation)||value.conversation<1||!Number.isSafeInteger(value.workspace)||value.workspace<1
   ||!/^[A-Za-z0-9_-]{16,64}$/.test(value.creation)||!/^[A-Za-z0-9_-]{16,64}$/.test(value.operation)
   ||!/^[a-f0-9]{64}$/.test(value.expected)||!/^[a-f0-9]{64}$/.test(value.hash)||!/^[a-f0-9]{64}$/.test(value.capabilityHash)
   ||!['created','replaced'].includes(value.action)||!Number.isSafeInteger(value.expires)||value.expires<1)throw Error();
  enrollmentReceipt=value;enrollmentSay('An activation is unconfirmed. Keep the downloaded code and paste it below to retry the same operation.',true);if($('recovery-details'))$('recovery-details').open=true;
 }catch{enrollmentDamaged=true;enrollmentSay('Unconfirmed activation metadata could not be read. Keep any downloaded code. Review and explicitly discard the local retry before starting another operation.',true)}
}
function syncFactors(){
 if(!$('enrollment-section'))return;
 const unresolved=enrollmentPending(),access=!!saved?.conversation,older=olderRecoveryPending();
 $('enrollment-section').hidden=!access&&!unresolved&&!older;
 if(older&&!factorBusy&&!unresolved){enrollmentOlderWarning=true;enrollmentSay(older==='kit'?'Finish saving the current recovery code above, then choose I saved the recovery code before preparing another code.':'A saved-code recovery retry is pending. Re-enter its old code below to finish, or explicitly discard that recovery retry before preparing another code.',true)}
 else if(enrollmentOlderWarning&&!older&&!factorBusy&&!unresolved){enrollmentOlderWarning=false;enrollmentSay('The earlier recovery step is complete. Check the available options before preparing another code.');}
 $('enrollment-options').hidden=unresolved;$('enrollment-options').disabled=!!factorBusy||!!pending||!access||!!older;
 $('enrollment-prepare').hidden=!enrollmentInfo||enrollmentInfo.state==='unavailable'||!!enrollmentCandidate||unresolved;
 $('enrollment-prepare').disabled=!!factorBusy||!!pending||!access||!!older;
 $('enrollment-code-panel').hidden=!enrollmentCandidate;
 $('enrollment-code').value=enrollmentCandidate?JSON.stringify(enrollmentCandidate.code):'';
 $('enrollment-download').disabled=!!factorBusy;
 $('enrollment-replace-label').hidden=enrollmentCandidate?.action!=='replaced';
 $('enrollment-activate').hidden=unresolved;
 $('enrollment-cancel-prepared').hidden=unresolved;$('enrollment-cancel-prepared').disabled=!!factorBusy;
 $('enrollment-activate').disabled=!!factorBusy||!!pending||!access||!!older||!enrollmentCandidate||!enrollmentDownloaded||(enrollmentCandidate.action==='replaced'&&!$('enrollment-replace-confirm').checked);
 $('enrollment-retry-form').hidden=!enrollmentReceipt;
 $('enrollment-retry-form').querySelector('button').disabled=!!factorBusy||!!pending||!access||!!older;
 $('enrollment-discard').hidden=!unresolved;$('enrollment-discard').disabled=!!factorBusy;
 $('recover-form').querySelector('button').disabled=!!factorBusy||unresolved;
 $('prepare-kit').hidden=access;$('prepare-kit').disabled=!!factorBusy||unresolved;
 $('discard-recovery').disabled=!!factorBusy||unresolved;
 $('new').disabled=!!factorBusy||unresolved;
 const sender=$('message-form').querySelector('button');
 if(factorBusy&&!sender.disabled){sender.disabled=true;factorDisabledSend=true}
 else if(!factorBusy&&factorDisabledSend){sender.disabled=false;factorDisabledSend=false}
}
function resetEnrollmentView(){
 enrollmentInfo=null;enrollmentCandidate=null;enrollmentDownloaded=false;
 if($('enrollment-retry-code'))$('enrollment-retry-code').value='';
 if($('enrollment-replace-confirm'))$('enrollment-replace-confirm').checked=false;
 enrollmentSay('Check the available recovery options for this ticket.');syncFactors();
}
function enrollmentOwns(access,g){return saved===access&&generation===g}
async function enrollmentAuthority(receipt){
 return !!saved?.conversation&&saved.conversation===receipt.conversation&&saved.workspace===receipt.workspace&&saved.creationId===receipt.creation&&await accessHash(saved)===receipt.capabilityHash;
}
async function activateEnrollment(receipt){
 if(factorBusy||pending)return;
 if(!await enrollmentAuthority(receipt)){enrollmentSay('This activation belongs to different or expired browser access. Keep the saved code; it cannot be activated from this conversation.',true);return}
 if(factorBusy||pending||olderRecoveryPending()||enrollmentReceipt!==receipt)return;
 const access=saved,g=generation;factorBusy='enrollment';syncFactors();enrollmentSay('Confirming this saved recovery code…');
 try{
  const ack=await api('visitor-recovery-save',{operation_id:receipt.operation,expected_state:receipt.expected,proof_hash:receipt.hash});
  if(!enrollmentOwns(access,g))return;
  if(Number(ack.conversation_id)!==receipt.conversation||Number(ack.workspace_id)!==receipt.workspace||ack.creation_id!==receipt.creation||ack.action!==receipt.action
   ||Number(ack.recovery_expires)!==receipt.expires||!Number.isSafeInteger(Number(ack.access_expires)))throw Error('The activation response could not be verified.');
  // Clearing metadata cannot undo a confirmed server operation.
  let cleared=true;try{localStorage.removeItem(enrollmentKey)}catch{cleared=false}
  if(cleared)enrollmentReceipt=null;
  enrollmentCandidate=null;enrollmentInfo=null;enrollmentDownloaded=false;$('enrollment-replace-confirm').checked=false;
  enrollmentSay((ack.action==='replaced'?'Replacement recovery code activated. The previous code no longer works.':'Recovery code activated for this conversation.')+' Valid until '+enrollmentExpiry(Number(ack.recovery_expires))+'.'+(cleared?'':' Local retry metadata could not be cleared; keep the code and clear the retry before another change.'));
 }catch(error){if(enrollmentOwns(access,g))enrollmentSay(error.message+' Activation was not confirmed. Keep the downloaded code and retry the same operation; do not prepare another code.',true)}
 finally{if(enrollmentOwns(access,g)){factorBusy=false;syncFactors()}}
}
if($('enrollment-section')){
 $('enrollment-options').onclick=async()=>{
  if(factorBusy||pending||olderRecoveryPending()||enrollmentPending()||!saved?.conversation)return;
  // A prepared code belongs to the previously reviewed state, never to a refresh.
  enrollmentInfo=null;enrollmentCandidate=null;enrollmentDownloaded=false;$('enrollment-replace-confirm').checked=false;
  const access=saved,g=generation;factorBusy='status';syncFactors();enrollmentSay('Checking recovery options for this ticket…');
  try{
   const value=await api('visitor-recovery-status');if(!enrollmentOwns(access,g))return;
   if(!['absent','available','unavailable'].includes(value.state)||value.creation_id!==access.creationId||!Number.isSafeInteger(value.recovery_expires)
    ||(value.state!=='unavailable'&&!/^[a-f0-9]{64}$/.test(value.state_token)))throw Error('Recovery options could not be verified.');
   enrollmentInfo=value;
   $('enrollment-prepare').textContent=value.state==='available'?'Prepare replacement recovery code':'Prepare recovery code for this conversation';
   enrollmentSay(value.state==='unavailable'?'Recovery setup is unavailable for this ticket. It may be disabled, expired or revoked. No code was changed.':(value.state==='available'?'A recovery code already exists. Replacing it stops the previous code from working. Its deadline stays ':'You can add a recovery code to this existing ticket. Its deadline is ')+enrollmentExpiry(value.recovery_expires)+'.');
  }catch(error){if(enrollmentOwns(access,g)){enrollmentInfo=null;enrollmentSay(error.message+' No recovery code was changed.',true)}}
  finally{if(enrollmentOwns(access,g)){factorBusy=false;syncFactors()}}
 };
 $('enrollment-prepare').onclick=()=>{
  if(factorBusy||pending||olderRecoveryPending()||enrollmentPending()||enrollmentCandidate||!enrollmentInfo||enrollmentInfo.state==='unavailable'||!saved?.conversation)return;
  enrollmentCandidate={code:{v:1,site,creation_id:enrollmentInfo.creation_id,proof:secret()},action:enrollmentInfo.state==='available'?'replaced':'created'};
  enrollmentDownloaded=false;$('enrollment-replace-confirm').checked=false;enrollmentSay('This code is prepared only. Download and save it, then explicitly activate it.');syncFactors();
 };
 $('enrollment-download').onclick=()=>{
  if(factorBusy||!enrollmentCandidate)return;
  try{const url=URL.createObjectURL(new Blob([JSON.stringify(enrollmentCandidate.code)],{type:'application/json'})),a=document.createElement('a');a.href=url;a.download='sitecritter-recovery.json';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);enrollmentDownloaded=true;syncFactors()}
  catch{enrollmentSay('The code could not be downloaded. No activation was sent. Keep this page open and try the download again.',true)}
 };
 $('enrollment-cancel-prepared').onclick=()=>{if(factorBusy||enrollmentPending())return;enrollmentCandidate=null;enrollmentDownloaded=false;$('enrollment-replace-confirm').checked=false;enrollmentSay('Prepared code discarded. No activation was sent.');syncFactors()};
 $('enrollment-replace-confirm').onchange=syncFactors;
 $('enrollment-activate').onclick=async()=>{
  if(factorBusy||pending||olderRecoveryPending()||enrollmentPending()||!enrollmentCandidate||!enrollmentDownloaded||!enrollmentInfo||!saved?.conversation
   ||(enrollmentCandidate.action==='replaced'&&!$('enrollment-replace-confirm').checked))return;
  const access=saved,g=generation,candidate=enrollmentCandidate,info=enrollmentInfo;
  const hash=await sha(candidate.code.proof),capabilityHash=await accessHash(access);
  if(!enrollmentOwns(access,g)||candidate!==enrollmentCandidate||factorBusy||pending||olderRecoveryPending()||enrollmentPending())return;
  const receipt={v:1,site,conversation:access.conversation,workspace:access.workspace,creation:info.creation_id,operation:crypto.randomUUID(),expected:info.state_token,hash,capabilityHash,action:candidate.action,expires:info.recovery_expires};
  try{if(localStorage.getItem(enrollmentKey)!==null){readEnrollment();syncFactors();enrollmentSay('An existing activation retry must be reviewed before preparing another operation.',true);return}localStorage.setItem(enrollmentKey,JSON.stringify(receipt))}catch{enrollmentSay('Retry metadata could not be saved. No activation was sent. Keep the downloaded code and this page open.',true);return}
  enrollmentReceipt=receipt;syncFactors();await activateEnrollment(receipt);
 };
 $('enrollment-retry-form').onsubmit=async e=>{
  e.preventDefault();if(factorBusy||pending||olderRecoveryPending()||!enrollmentReceipt)return;
  const raw=$('enrollment-retry-code').value;$('enrollment-retry-code').value='';
  try{
   const code=parseKit(raw),receipt=enrollmentReceipt;
   if(code.creation_id!==receipt.creation||await sha(code.proof)!==receipt.hash||enrollmentReceipt!==receipt)throw Error('Use the exact downloaded code for this unconfirmed activation.');
   enrollmentCandidate={code,action:receipt.action};enrollmentDownloaded=true;await activateEnrollment(receipt);
  }catch(error){enrollmentSay(error.message+' No new activation was sent.',true);syncFactors()}
 };
 $('enrollment-discard').onclick=()=>{
  if(factorBusy||!enrollmentPending())return;
  if(!confirm('Activation may already have saved this code. Keep the downloaded code private before discarding its local retry. Discarding does not revoke or undo a saved code. Continue?'))return;
  try{localStorage.removeItem(enrollmentKey)}catch{enrollmentSay('The local retry could not be removed. Keep the saved code and try clearing it again.',true);return}
  enrollmentReceipt=null;enrollmentDamaged=false;resetEnrollmentView();enrollmentSay('Local activation retry discarded. No saved code was changed. Check the current options before preparing another code.');
 };
}

if($('recover-form')){
 $('prepare-kit').onclick=async()=>{
  await accessReady;
  if(factorBusy||opening||enrollmentPending())return;
  if(saved?.conversation){$('enrollment-section').hidden=false;$('enrollment-section').scrollIntoView({block:'nearest'});enrollmentSay('Use Protect this conversation to prepare a code for this existing ticket.');return}
  if(pending||saved?.recoveryHash){say('Recovery codes must be prepared before the first message. Keep your saved code, or start a different conversation.',true);return}
  try{await ensureSaved()}catch(error){say(error.message,true);return}
  const access=saved,g=generation,proof=secret(),digest=await sha(proof);
  if(!enrollmentOwns(access,g)||access.conversation||access.recoveryHash||pending)return;
  access.recoveryHash=digest;persist();showKit({v:1,site,creation_id:saved.creationId,proof},true,false);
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
  e.preventDefault();await accessReady;if(factorBusy||opening||enrollmentPending())return;if(pending||$('body').value.trim()){say('Send or clear your message draft before recovering a conversation.',true);return}
  const text=$('old-kit').value;$('old-kit').value='';factorBusy='recover';syncFactors();e.submitter.disabled=true;
  try{
   const old=parseKit(text),keys=await pendingRecovery(old),replacement={v:1,site,creation_id:old.creation_id,proof:keys.proof};
   showKit(replacement,false,true);
   const ack=await cookieCall('recover',{creation_id:old.creation_id,proof:old.proof,operation_id:keys.operation,replacement_capability:keys.capability,replacement_proof:keys.proof});
   if(Number(ack.access_expires)*1000<=Date.now()){
    showKit(replacement,true,true);say('Recovery confirmed. Save the replacement recovery code, then use it to renew browser access.');return;
   }
   const fingerprint=await sha(keys.capability);
   let confirmed=null;
   try{confirmed=cookieAccess(await cookieCall('visitor-cookie-status'))}catch{}
   const recovered=confirmed?.creationId===old.creation_id&&confirmed.conversation===Number(ack.conversation_id)
    &&confirmed.workspace===Number(ack.workspace_id)&&confirmed.capabilityHash===fingerprint?confirmed:
    {transport:'memory',capability:keys.capability,creationId:old.creation_id,conversation:Number(ack.conversation_id),
     workspace:Number(ack.workspace_id),expires:Number(ack.access_expires)*1000};
   generation++;staleCreation=null;saved=recovered;discardLegacy();persist();cursor=0;rendered.clear();$('messages').replaceChildren();$('subject').value='';clearConversationIndicators();$('subject-label').hidden=true;$('subject').required=false;
   showKit(replacement,true,true);say('Conversation recovered. Save the replacement recovery code; the previous code is now replaced.'
    +(saved.transport==='memory'?' Keep this page open to retain browser access.':''));await refresh();
  }catch(error){say(error.message+' Recovery was not confirmed. Keep your original code and encrypted retry; re-enter the same code to retry. A prepared replacement becomes valid only if recovery was saved.',true)}finally{factorBusy=false;e.submitter.disabled=false;resetEnrollmentView();syncFactors()}
 };
}
$('new').onclick=async()=>{
 await accessReady;
 if(factorBusy||opening||enrollmentPending())return;
 const warning=pending?' A message awaiting confirmation may already be saved. Starting again abandons its retry.':'';
 if(!confirm('Start a different conversation? Your topic and message drafts will be cleared. This browser will stop retaining access to this one. Keep any saved recovery code separately.'+warning))return;
 const creationId=saved?.transport==='cookie'?saved.creationId:staleCreation;
 if(creationId){
  factorBusy='clear';syncFactors();
  try{await cookieCall('visitor-cookie-clear',{creation_id:creationId})}
  catch(error){say(error.message+' This conversation was not cleared.',true);return}
  finally{factorBusy=false;syncFactors()}
 }
 clearConversationContext();generation++;saved=null;staleCreation=null;pending=null;cursor=0;rendered.clear();discardLegacy();persist();
 hideKit();resetEnrollmentView();if($('old-kit'))$('old-kit').value='';$('messages').replaceChildren();$('subject-label').hidden=false;$('subject').required=true;say('Ready for a new conversation.');
};
const accessReady=initializeAccess().then(()=>{
 readEnrollment();syncFactors();
 if(saved?.conversation){$('subject-label').hidden=true;$('subject').required=false;refresh()}
});
window.addEventListener('pagehide',()=>{clearConversationContext();hideKit();enrollmentCandidate=null;if($('enrollment-code'))$('enrollment-code').value='';if($('enrollment-retry-code'))$('enrollment-retry-code').value='';if($('old-kit'))$('old-kit').value='';$('body').value='';$('messages').replaceChildren()});
window.addEventListener('pageshow',e=>{if(e.persisted)location.reload()});
setInterval(refresh,5000);
notifyParent('sitecritter-support-ready');
