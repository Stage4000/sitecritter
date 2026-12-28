import {SupportBatchTriage} from './batch-triage.js?v=1';
import {quietHours,inQuietHours} from './quiet-hours.js?v=1';
import {queueFilterTuple} from './queue-filters.js?v=1';
const $=id=>document.getElementById(id);
const isTicketNumberSearch=value=>/^#[1-9][0-9]*$/.test(value);
const panelSurface=document.querySelector('[data-support-surface=admin-panel]')!==null;
let workspace=0,csrf='',conversation=0,version=0,cursor=0,busy=false,timer,epoch=0,notify=false,quiet=false,known=new Map(),booted=false,pending=null,activeUser=0,rendered=new Set();
let transcriptMayDownload=false;
let pollingInbox=false,queuedTicketFilter=null;
let ticketDirty=false,ticketConflict=false,editVersion=0;
let notificationProblem=false,deviceCursor='',deviceBusy=false,deviceReadVersion=0;
let notificationGeneration=0,visibleNotification=null,visibleNotificationTicket=null;
let visibleTestNotification=null,testNotificationTimer;
let alertAudience='all',alertAudienceScope=null;
let hoursScope=null,scheduledHours=null;
const notificationPauseMilliseconds=30*60*1000;
let notificationPauseUntil=0;
let filterScope=null,savedQueueFilters=null;
let moreHistoryRequest=null;
let inboxBefore=0,nextInboxBefore=0,inboxStatus='',inboxSearch='',inboxAssignment='',inboxReading='',inboxOrder='';
const batchTriage=$('support-batch')?new SupportBatchTriage({api,reload:loadInbox,canMutate:()=>!busy&&!pending}):{sync(){},clearPrivate(){}};
const pendingGuidance='Reply confirmation is pending. Use Send with the original text and Internal note setting to retry safely. Polling does not resend replies.';
const state=(text,error=false)=>{
 const status=$('status');
 if(status.textContent!==text)status.textContent=text;
 if(status.dataset.error!==String(error))status.dataset.error=String(error);
};
async function api(action,data={},get=false,operation=null){
 const requestEpoch=epoch;
 if(navigator.onLine===false)throw Error('You are offline. Reconnect before sending or loading support updates.');
 const payload={action,workspace,...data};
 const options={credentials:'same-origin',cache:'no-store'};
 let url='/support-api.php';
 if(get)url+='?'+new URLSearchParams(payload);
 else Object.assign(options,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf,'X-Support-User':String(activeUser)},body:JSON.stringify(payload)});
 if(panelSurface)options.headers={...options.headers,'X-SiteCritter-Support-Surface':'admin-panel'};
 const response=await fetch(url,options);const result=await response.json();
 if(!response.ok){
 if((response.status===401||response.status===403)&&requestEpoch===epoch&&(!operation||pending===operation)){
  clearPrivate(response.status===401?'Sign in to continue':'Support access unavailable');state(result.error||'Support unavailable',true);
 }
 const error=Error(result.error||'Support unavailable');error.status=response.status;throw error;
 }return result;
}
function node(tag,text,cls){const n=document.createElement(tag);n.textContent=text;if(cls)n.className=cls;return n}
function messageTime(value,prefix='Saved'){
 if(!['number','string'].includes(typeof value))return null;
 const seconds=Number(value);if(!Number.isSafeInteger(seconds)||seconds<=0)return null;
 const date=new Date(seconds*1000);if(!Number.isFinite(date.getTime()))return null;
 const label=new Intl.DateTimeFormat(undefined,{year:'numeric',month:'short',day:'numeric',hour:'2-digit',minute:'2-digit',timeZoneName:'short'}).format(date);
 const time=node('time',prefix+' '+label);time.dateTime=date.toISOString();time.title=prefix+' '+date.toISOString();return time;
}
function option(value,text){const n=node('option',text);n.value=String(value);return n}
function choices(id,rows,empty,force=false){
 const select=$(id),selected=select.value;
 if(!force&&document.activeElement===select)return;
 select.replaceChildren(option('',empty),...rows.map(row=>option(row.id,row.name)));
 select.value=selected;
}
function unreadCount(ticket){
 const unread=Number(ticket.unread);
 return Number.isSafeInteger(unread)&&unread>0?unread:0;
}
function showUnreadFallback(available){
 const fallback=$('notification-unread-fallback');
 if(fallback)fallback.hidden=!available;
}
$('notification-unread-fallback')?.querySelector('a')?.addEventListener('click',event=>{
 event.preventDefault();
 const panel=$('unread-activity');
 if(panel.hidden)return;
 // Reveal saved activity without opening a ticket or acknowledging a message.
 panel.open=true;
 panel.querySelector('summary').focus();
});
function clearUnreadActivity(){
 $('unread-activity').hidden=true;
 showUnreadFallback(false);
 $('unread-activity-list').replaceChildren();
 $('unread-activity-more').hidden=true;
 $('unread-activity-empty').hidden=false;
}
function reconcileActivityRows(panel,list,rows){
 const focused=list.contains(document.activeElement)?document.activeElement:null;
 const retained=new Set(rows);
 // Remove old rows first so the links below them stay in place.
 for(const old of [...list.children])if(!retained.has(old))old.remove();
 for(let index=0;index<rows.length;index++)if(list.children[index]!==rows[index])list.insertBefore(rows[index],list.children[index]||null);
 if(!focused)return;
 if(!list.contains(focused))panel.querySelector('summary').focus({preventScroll:true});
 else if(document.activeElement!==focused)focused.focus({preventScroll:true});
}
function showUnreadActivity(activity){
 if(!activity||!Array.isArray(activity.items)){clearUnreadActivity();return}
 const panel=$('unread-activity'),list=$('unread-activity-list');
 panel.hidden=false;
 showUnreadFallback(true);
 const previous=new Map([...list.children].map(row=>[row.dataset.eventId,row]));
 const rows=[];
 for(const item of activity.items){
  const eventId=Number(item.event_id),ticketId=Number(item.conversation_id);
  if(!Number.isSafeInteger(eventId)||eventId<1||!Number.isSafeInteger(ticketId)||ticketId<1||typeof item.subject!=='string')continue;
  const key=String(eventId),row=previous.get(key)||document.createElement('li');
  row.dataset.eventId=key;
  if(!previous.has(key)){
   const link=node('a','Ticket #'+ticketId+' · '+item.subject);
   link.href=location.pathname+'?'+new URLSearchParams({workspace:String(workspace),ticket:String(ticketId)});
   link.onclick=event=>{event.preventDefault();openTicket(ticketId,true)};
   row.append(link);
   const time=messageTime(item.created_at);if(time)row.append(time);
  }
  rows.push(row);
 }
 reconcileActivityRows(panel,list,rows);
 $('unread-activity-empty').hidden=rows.length>0;
 $('unread-activity-more').hidden=activity.has_more!==true;
 const summary=panel.querySelector('summary');
 const label='Unread messages · '+(rows.length===6&&activity.has_more?'6+':rows.length);
 if(summary.textContent!==label)summary.textContent=label;
}
function clearAssignmentActivity(){
 $('assignment-activity').hidden=true;
 $('assignment-activity-list').replaceChildren();
 $('assignment-activity-more').hidden=true;
 $('assignment-activity-empty').hidden=false;
}
function showAssignmentActivity(activity){
 if(!activity||!Array.isArray(activity.items)){clearAssignmentActivity();return}
 const panel=$('assignment-activity'),list=$('assignment-activity-list');
 panel.hidden=false;
 const previous=new Map([...list.children].map(row=>[row.dataset.eventId,row]));
 const rows=[];
 for(const item of activity.items){
  const eventId=Number(item.event_id),ticketId=Number(item.conversation_id);
  if(!Number.isSafeInteger(eventId)||eventId<1||!Number.isSafeInteger(ticketId)||ticketId<1||typeof item.subject!=='string')continue;
  const key=String(eventId),row=previous.get(key)||document.createElement('li');
  row.dataset.eventId=key;
  let link=row.querySelector('a');
  if(!link){
   link=node('a','');
   link.href=location.pathname+'?'+new URLSearchParams({workspace:String(workspace),ticket:String(ticketId)});
   link.onclick=event=>{event.preventDefault();openTicket(ticketId,true)};
   row.append(link);
   const time=messageTime(item.created_at,'Assigned');if(time)row.append(time);
  }
  const label='Ticket #'+ticketId+' · '+item.subject+' · '+item.status;
  if(link.textContent!==label)link.textContent=label;
  rows.push(row);
 }
 reconcileActivityRows(panel,list,rows);
 $('assignment-activity-empty').hidden=rows.length>0;
 $('assignment-activity-more').hidden=activity.has_more!==true;
 const summary=panel.querySelector('summary');
 const label='Recently assigned to me · '+(rows.length===6&&activity.has_more?'6+':rows.length);
 if(summary.textContent!==label)summary.textContent=label;
}
async function loadInbox(){
 const generation=epoch,result=await api('inbox',{...(inboxBefore||{}),...(inboxOrder?{order:inboxOrder}:{}),status:inboxStatus,assignment:inboxAssignment,reading:inboxReading,...(inboxSearch?{search:inboxSearch}:{})},true);
 if(generation!==epoch)return;
 const changedUser=activeUser&&activeUser!==Number(result.user_id);
 if(changedUser)clearPrivate('Select a ticket');
 activeUser=Number(result.user_id);loadQuietHours();loadAlertAudience();
 if(loadSavedQueueFilters())return loadInbox();
 transcriptMayDownload=result.persistent===false;
 $('download-ticket-transcript').hidden=!transcriptMayDownload;
 $('ticket-transcript-help').hidden=!transcriptMayDownload;
 if(notify&&Notification.permission!=='granted')stopNotifications('Browser permission was removed. The inbox still receives updates.');
 // A saved read or a queue change supersedes an alert, including in All tickets mode.
 if(visibleNotificationTicket!==null&&!result.tickets.some(ticket=>ticket.id===visibleNotificationTicket&&mayAlertFor(ticket)&&unreadCount(ticket)>0))closeNotification();
 choices('workspace',result.workspaces,'Choose a support workspace',changedUser);if(changedUser)$('workspace').value=String(workspace);
 choices('assigned',result.agents,'Unassigned',changedUser);
 selfAssignmentControl();
 deviceControls(result);
 $('inbox-empty').hidden=result.tickets.length>0||Boolean(inboxSearch);
 $('inbox-empty').textContent=inboxBefore?(inboxOrder==='activity'?'No more tickets match this filter.':'No older tickets match this filter.'):'No tickets match this filter.';
 const last=result.tickets.at(-1);
 // Old API responses did not include a cursor; retain compatibility during a staged deploy.
 nextInboxBefore=result.next===undefined
  ?(result.tickets.length===100?{before:last.id,...(inboxOrder==='activity'?{before_activity:last.updated_at}:{})}:0)
  :(result.next||0);
 $('older-tickets').disabled=!nextInboxBefore;$('newest-tickets').disabled=!inboxBefore;
 $('older-tickets').textContent=inboxOrder==='activity'?'Next page':'Older tickets';
 $('newest-tickets').textContent=inboxOrder==='activity'?'First page':'Newest tickets';
 csrf=result.csrf;batchTriage.sync(workspace+':'+activeUser,result.tickets,result.agents);let unreadTickets=0,newUnreadTickets=0;const previousButtons=new Map([...$('inbox').children].map(button=>[button.dataset.ticketId,button])),buttons=[];
 for(const ticket of result.tickets){
  const key=String(ticket.id),button=previousButtons.get(key)||node('button','');
  const label='Ticket #'+ticket.id+' · '+ticket.subject+' · '+ticket.status+' · '+ticket.unread+' unread';
  if(button.textContent!==label)button.textContent=label;
  button.dataset.ticketId=key;button.type='button';button.onclick=()=>openTicket(ticket.id,true);buttons.push(button);
  const previous=known.get(ticket.id),unread=unreadCount(ticket);
  const isUnread=unread>0, candidate=Number(ticket.last_visitor_message_id);
  const lastVisitor=Number.isSafeInteger(candidate)&&candidate>=0?candidate:null;
  // Another tab can mark older messages read before a new reply, leaving the
  // count unchanged. Compare durable message order when both polls support it.
  const advanced=lastVisitor!==null&&previous?.lastVisitor!=null
   ?lastVisitor>previous.lastVisitor:unread>(previous?.unread??0);
  const arrived=booted&&isUnread&&advanced;
  if(isUnread)unreadTickets++;
  if(arrived)newUnreadTickets++;
  if(arrived&&mayAlertFor(ticket)&&!notificationsQuiet()&&notify&&Notification.permission==='granted'){
   // No message body, requester name or subject on the lock screen.
   try{
    closeNotification();
    const boundWorkspace=workspace,boundUser=activeUser,boundGeneration=notificationGeneration;
    const n=new Notification('SiteCritter support',{body:'Your support inbox has new activity.',tag:'sc-support-inbox'});
    visibleNotification=n;visibleNotificationTicket=ticket.id;
    n.onclick=()=>{
     if(visibleNotification!==n||!notify||notificationsQuiet()||Notification.permission!=='granted'||workspace!==boundWorkspace||
      activeUser!==boundUser||notificationGeneration!==boundGeneration)return;
     closeNotification();window.focus();openTicket(ticket.id);
    };
   }catch{stopNotifications('Browser notifications are unavailable. Use the inbox.');notificationProblem=true}
  }
  known.set(ticket.id,{unread,lastVisitor:lastVisitor===null?null:Math.max(lastVisitor,previous?.lastVisitor??0)});
 }
 showUnreadState(unreadTickets,newUnreadTickets);
 showUnreadActivity(result.unread_activity);
 showAssignmentActivity(result.assignment_activity);
 const byNumber=isTicketNumberSearch(inboxSearch);
 $('ticket-search-summary').textContent=inboxSearch?(byNumber?'Ticket number: ':'Subject contains: ')+inboxSearch+'.':'Showing all tickets matching the current filters.';
 $('clear-search').disabled=!inboxSearch;
 $('empty-inbox').textContent=byNumber?'No ticket matches this number and the current filters.':inboxSearch?'No tickets match this subject search.':'No tickets on this page.';
 $('empty-inbox').hidden=result.tickets.length!==0||!inboxSearch;
 booted=true;
 // Insert new tickets without replacing a focused existing control. Skipping
 // the whole list while focused would hide incoming tickets indefinitely.
 const focusedTicket=document.activeElement?.parentElement===$('inbox')?document.activeElement:null;
 for(let index=0;index<buttons.length;index++){
  const current=$('inbox').children[index];if(current!==buttons[index])$('inbox').insertBefore(buttons[index],current||null);
 }
 for(const old of [...$('inbox').children])if(!buttons.includes(old)){
  const focused=old===document.activeElement;old.remove();if(focused)(buttons[0]||$('ticket-search')).focus();
 }
 if(focusedTicket&&buttons.includes(focusedTicket)&&document.activeElement!==focusedTicket){
  focusedTicket.focus({preventScroll:true});
 }
 if(pending)state(pendingGuidance,true);
 else if(ticketConflict)state('Ticket changed. Reload ticket settings before trying again. Your reply draft is kept.',true);
 else if(ticketDirty)state('Ticket settings have unsaved changes. Update or reload them.');
 else if(notificationProblem)state('Browser notifications are unavailable. The inbox is still connected.');
 else state('Connected. Messages are saved on the server.');
 return result.tickets.length;
}
function clearUnreadState(){
 $('inbox-unread-count').textContent='';
 $('inbox-new-activity').textContent='';
}
function showUnreadState(unreadTickets,newUnreadTickets){
 const summary=$('inbox-unread-count');
 const text=unreadTickets>0?unreadTickets+' '+(unreadTickets===1?'ticket':'tickets')+' with unread activity on this page.':'No unread tickets on this page.';
 if(summary.textContent!==text)summary.textContent=text;
 const announcement=$('inbox-new-activity');
 if(!booted&&announcement.textContent)announcement.textContent='';
 if(newUnreadTickets>0){
  announcement.replaceChildren(node('span','New unread activity in '+newUnreadTickets+' '+(newUnreadTickets===1?'ticket.':'tickets.')));
 }
}
function resetTicketHandoff(){
 $('ticket-handoff').hidden=true;$('ticket-link-fallback').hidden=true;
 $('ticket-link-address').value='';$('ticket-link-status').textContent='';
 $('download-ticket-transcript').disabled=false;$('ticket-transcript-status').textContent='';
}
$('copy-ticket-link').onclick=async()=>{
 if($('ticket-handoff').hidden||!Number.isSafeInteger(workspace)||workspace<1||!Number.isSafeInteger(conversation)||conversation<1)return;
 const generation=epoch,id=conversation;
 const url=new URL(location.pathname,location.origin);
 url.search=new URLSearchParams({workspace:String(workspace),ticket:String(id)}).toString();
 const current=()=>generation===epoch&&id===conversation&&!$('ticket-handoff').hidden;
 try {
  await navigator.clipboard.writeText(url.href);
  if(current()){
   $('ticket-link-address').value='';$('ticket-link-fallback').hidden=true;
   $('ticket-link-status').textContent='Ticket link copied. It only works for people with access to this inbox.';
  }
 }catch{
  if(!current())return;
  const input=$('ticket-link-address');
  input.value=url.href;$('ticket-link-fallback').hidden=false;
  $('ticket-link-status').textContent='Clipboard unavailable. Copy the selected link. Inbox access is still required.';
  input.focus();input.select();
 }
};
$('download-ticket-transcript').onclick=async()=>{
 if(!transcriptMayDownload||$('ticket-handoff').hidden||!Number.isSafeInteger(conversation)||conversation<1)return;
 const button=$('download-ticket-transcript'),notice=$('ticket-transcript-status');
 const generation=epoch,id=conversation,workspaceId=workspace,user=activeUser;
 const current=()=>generation===epoch&&id===conversation&&workspaceId===workspace&&user===activeUser&&!$('ticket-handoff').hidden;
 button.disabled=true;notice.textContent='Preparing the customer-visible conversation…';
 try {
  const result=await api('public-transcript',{conversation:id});
  if(!current())return;
  if(Number(result.ticket_id)!==id||result.format!=='text'||typeof result.transcript!=='string'||result.transcript.length===0||result.transcript.length>524288)throw Error('The transcript could not be verified. No file was saved.');
  const url=URL.createObjectURL(new Blob([result.transcript],{type:'text/plain;charset=utf-8'}));
  try{
   const link=node('a','');link.href=url;link.download='support-ticket-'+id+'.txt';link.hidden=true;document.body.append(link);
   try{link.click()}finally{link.remove()}
   notice.textContent='Conversation download started. Internal notes were not included.';
  }finally{setTimeout(()=>URL.revokeObjectURL(url),1000)}
 }catch(error){if(current())notice.textContent=error.message}
 finally{if(current())button.disabled=false}
};
function clearTicketLink(){
 const url=new URL(location.href);url.searchParams.delete('ticket');history.replaceState(null,'',url.pathname+url.search+url.hash);
}
async function openTicket(id,fromQueue=false){
 if(pending){state('Resolve the uncertain reply before switching tickets, or reload to abandon it.',true);return}
 const queueFocus=panelSurface&&fromQueue?document.activeElement:null;
 const idNumber=Number(id);
 if(idNumber===conversation){
  const requestedEpoch=epoch;
  try{await loadHistory(queueFocus)}catch(error){if(requestedEpoch===epoch&&idNumber===conversation)state(error.message,true)}
  return;
 }
 if(!canLeave())return;
 history.replaceState(null,'','?'+new URLSearchParams({workspace:String(workspace),ticket:String(id)}));
 $('ticket-reference').textContent='';$('ticket-reference').hidden=true;resetTicketHandoff();
 conversation=idNumber;cursor=0;version=0;ticketDirty=false;ticketConflict=false;editVersion=0;$('refresh-ticket').hidden=true;rendered.clear();$('messages').replaceChildren();clearHistoryPage();$('internal').checked=false;updateReplyMode();epoch++;$('assign-self').disabled=true;
 const requestedEpoch=epoch;
 try{await loadHistory(queueFocus)}catch(e){
  if(requestedEpoch!==epoch||conversation!==idNumber)return;
  if(e.status===404){conversation=0;cursor=0;version=0;epoch++;$('subject').textContent='Ticket unavailable';clearTicketLink()}
  state(e.message,true);
 }; // No implicit read acknowledgement until content is actually shown.
}
function clearHistoryPage(){
 moreHistoryRequest=null;$('more-messages').hidden=true;$('more-messages').disabled=false;$('history-page-hint').hidden=true;
 if(panelSurface)$('messages').dispatchEvent(new Event('support-history-change'));
}
$('more-messages').onclick=async()=>{
 if(!conversation||moreHistoryRequest)return;
 const request={generation:epoch};moreHistoryRequest=request;$('more-messages').disabled=true;
 try{
  const count=await loadHistory();
  if(moreHistoryRequest===request&&request.generation===epoch&&typeof count==='number')state(count?'Loaded '+count+' more saved messages. Your reply draft is kept.':'All available saved messages are shown. Your reply draft is kept.');
 }catch(error){if(moreHistoryRequest===request)state(error.message,true)}
 finally{if(moreHistoryRequest===request){moreHistoryRequest=null;$('more-messages').disabled=false}}
};
async function loadHistory(queueFocus=null){
 if(!conversation)return;
 const generation=epoch,id=conversation,after=cursor,result=await api('history',{conversation:id,after},true);
 if(generation!==epoch||conversation!==id||after!==cursor||Number(result.ticket.version)<version)return;
 $('subject').textContent=result.ticket.subject;version=Number(result.ticket.version);
 $('ticket-reference').textContent='Ticket #'+result.ticket.id;$('ticket-reference').hidden=false;
 if(Number(result.ticket.id)===id)$('ticket-handoff').hidden=false;
 if(!ticketDirty&&document.activeElement!==$('ticket-status'))$('ticket-status').value=result.ticket.status;
 if(!ticketDirty&&document.activeElement!==$('assigned'))$('assigned').value=result.ticket.assigned_user_id||'';
 selfAssignmentControl();
 for(const message of result.messages){
  if(rendered.has(String(message.id)))continue;rendered.add(String(message.id));
  const row=node('article','','message'+(message.visibility==='internal'?' internal':''));
  const meta=node('div','','meta'),time=messageTime(message.created_at),body=node('div',message.body);
  if(panelSurface){
   row.dataset.messageType=message.visibility==='internal'?'note':message.author_kind;
   row.tabIndex=-1;body.className='staff-message-body';
   const author=message.visibility==='internal'?'Internal note':message.author_kind==='visitor'?'Requester':'Staff reply';
   meta.append(node('span',author));
   if(time)meta.append(time);
  }else{
   meta.textContent=message.author_kind+(message.visibility==='internal'?' · Internal note':'');
   if(time)meta.append(' · ',time);
  }
  row.append(meta,body);
  $('messages').append(row);
 }
 cursor=Math.max(cursor,Number(result.cursor));
 const hideMore=result.has_more!==true,moreChanged=$('more-messages').hidden!==hideMore;
 $('more-messages').hidden=hideMore;$('history-page-hint').hidden=hideMore;
 if(panelSurface&&(result.messages.length||moreChanged))$('messages').dispatchEvent(new Event('support-history-change'));
 // Skip the remaining queue controls after an explicit staff selection. A
 // poll, restored link or delayed response must never interrupt another task.
 if(queueFocus&&document.activeElement===queueFocus&&document.visibilityState==='visible'&&Number(result.ticket.id)===id){
  $('subject').focus({preventScroll:true});
  $('subject').scrollIntoView({block:'start',behavior:'instant'});
 }
 if(cursor&&document.visibilityState==='visible')await api('read',{conversation:id,message:cursor});
 return result.messages.length;
}
async function poll(){
 refreshQuietHours();
 if(!workspace||busy)return;busy=true;pollingInbox=true;
 // A poll can finish after the same ticket has been closed and reopened.
 // Match the selection generation as well as the ticket's numeric ID.
 const generation=epoch;
 try{
  await loadInbox();
  if(generation===epoch)await loadHistory();
 }catch(e){
  if(generation===epoch)state(e.message+(pending?' '+pendingGuidance:''),true);
 }
 finally{
  pollingInbox=false;busy=false;
  const filter=queuedTicketFilter;queuedTicketFilter=null;
  // Only replay the agent's explicit filter in the same authenticated inbox.
  if(filter&&filter.generation===epoch&&filter.workspace===workspace&&filter.user===activeUser){
   await ticketPage(0,...filter.values);
  }
 }
}
async function ticketPage(before,status=inboxStatus,assignment=inboxAssignment,reading=inboxReading,order=inboxOrder){
 if(busy)return;busy=true;const previous=inboxBefore,previousStatus=inboxStatus,previousAssignment=inboxAssignment,previousReading=inboxReading,previousOrder=inboxOrder,wasBooted=booted;inboxBefore=before;inboxStatus=status;inboxAssignment=assignment;inboxReading=reading;inboxOrder=order;booted=false;const generation=++epoch;
 try{await loadInbox();return generation===epoch}catch(error){if(generation===epoch){inboxBefore=previous;inboxStatus=previousStatus;inboxAssignment=previousAssignment;inboxReading=previousReading;inboxOrder=previousOrder;$('ticket-filter-status').value=inboxStatus;$('ticket-filter-assignment').value=inboxAssignment;$('ticket-filter-reading').value=inboxReading;$('ticket-order').value=inboxOrder;booted=wasBooted;state(error.message,true)}}finally{busy=false}
}
$('ticket-filter-form').onsubmit=e=>{
 e.preventDefault();
 const values=[$('ticket-filter-status').value,$('ticket-filter-assignment').value,$('ticket-filter-reading').value,$('ticket-order').value];
 if(pollingInbox&&workspace&&activeUser){
  queuedTicketFilter={values,generation:epoch,workspace,user:activeUser};
  state('Applying your ticket filters after the current inbox refresh.');
  return;
 }
 if(busy){state('Inbox updates are loading. Your filter choices are kept; try again in a moment.');return}
 ticketPage(0,...values);
};
$('older-tickets').onclick=()=>{if(nextInboxBefore)ticketPage(nextInboxBefore)};
$('newest-tickets').onclick=()=>ticketPage(0);
async function searchTickets(value,resetFilters=false){
 if(busy){state('Loading support updates. Try again when loading finishes.');return}
 const search=value.trim();
 if(new TextEncoder().encode(search).length>160){state('Search text must be at most 160 UTF-8 bytes.',true);return}
 const previous=inboxSearch,previousBefore=inboxBefore,wasBooted=booted;
 const previousFilters=[inboxStatus,inboxAssignment,inboxReading,inboxOrder];
 if(resetFilters){inboxStatus="";inboxAssignment="";inboxReading="";inboxOrder=""}
 busy=true;inboxSearch=search;inboxBefore=0;booted=false;epoch++;const generation=epoch;
 $('apply-search').disabled=true;$('clear-search').disabled=true;
 try{
  const count=await loadInbox();
  if(generation===epoch){
   $('ticket-search').value=inboxSearch;
   if(resetFilters){
    for(const id of ['ticket-filter-status','ticket-filter-assignment','ticket-filter-reading','ticket-order'])$(id).value='';
    if(document.activeElement===$('reset-staff-queue'))$('ticket-search').focus();
   }
   state((resetFilters?'Queue filters reset. ':inboxSearch?'Ticket search applied. ':'Search cleared. ')+count+' tickets on this page.');
  }
 }catch(error){
  if(generation===epoch){inboxSearch=previous;inboxBefore=previousBefore;[inboxStatus,inboxAssignment,inboxReading,inboxOrder]=previousFilters;booted=wasBooted;$('ticket-search').value=previous;state(error.message,true)}
 }finally{
  busy=false;$('apply-search').disabled=false;$('clear-search').disabled=!inboxSearch;
 }
}
$('ticket-search-form').onsubmit=e=>{e.preventDefault();searchTickets($('ticket-search').value)};
$('clear-search').onclick=()=>searchTickets('');
const resetStaffQueue=$('reset-staff-queue');
if(resetStaffQueue){resetStaffQueue.hidden=false;resetStaffQueue.onclick=()=>searchTickets('',true)}
function clearSearch(){
 inboxSearch='';$('ticket-search').value='';$('ticket-search-summary').textContent='';$('empty-inbox').hidden=true;$('clear-search').disabled=true;
}
$('workspace-form').onsubmit=async e=>{
 e.preventDefault();
 if(!canLeave()){$('workspace').value=workspace?String(workspace):'';return}
 batchTriage.clearPrivate();
 stopNotifications();clearUnreadState();clearUnreadActivity();clearAssignmentActivity();clearSavedQueueFilterView();
 clearQuietHoursView();clearAlertAudience();
 clearSearch();clearInterval(timer);epoch++;conversation=0;cursor=0;known.clear();booted=false;pending=null;updatePendingRestore();inboxBefore=0;nextInboxBefore=0;inboxStatus='';inboxAssignment='';inboxReading='';inboxOrder='';$('ticket-order').value='';$('ticket-filter-status').value='';$('ticket-filter-assignment').value='';$('ticket-filter-reading').value='';$('inbox-empty').hidden=true;$('assign-self').disabled=true;
 ticketDirty=false;ticketConflict=false;editVersion=0;$('refresh-ticket').hidden=true;
 $('inbox').replaceChildren();$('messages').replaceChildren();clearHistoryPage();$('body').value='';$('internal').checked=false;updateReplyMode();$('subject').textContent='Select a ticket';$('ticket-reference').textContent='';$('ticket-reference').hidden=true;resetTicketHandoff();
 workspace=Number($('workspace').value);if(!Number.isSafeInteger(workspace)||workspace<1)return;
 history.replaceState(null,'','?workspace='+workspace);
 const restore=initialTicket;initialTicket=0;const generation=epoch;
 await poll();if(restore&&generation===epoch&&activeUser>0)await openTicket(restore);timer=setInterval(poll,5000);
};
let draftDepartureWarning=false;
function warnAboutDraftDeparture(event){
 if(!$('body').value.trim())return;
 event.preventDefault();
 event.returnValue=true;
}
function syncDraftDepartureWarning(){
 const needed=$('body').value.trim()!=='';
 if(needed===draftDepartureWarning)return;
 draftDepartureWarning=needed;
 if(needed)window.addEventListener('beforeunload',warnAboutDraftDeparture);
 else window.removeEventListener('beforeunload',warnAboutDraftDeparture);
}
function updateReplyMode(){
 syncDraftDepartureWarning();
 $('reply-mode-hint').textContent=$('internal').checked
  ?"Only agents in this workspace can read this internal note. Send saves the note without replying to the visitor."
  :'Send saves a reply visible to the visitor in this conversation.';
}
$('body').addEventListener('input',syncDraftDepartureWarning);
$('internal').onchange=updateReplyMode;
updateReplyMode();
function updatePendingRestore(){
 const button=$('restore-reply');button.hidden=pending===null;button.disabled=Boolean(pending?.sending);
}
$('restore-reply').onclick=()=>{
 const operation=pending;if(!operation||operation.sending||operation.draft.conversation!==conversation)return;
 const draft=operation.draft,changed=$('body').value!==draft.body||$('internal').checked!==draft.internal;
 if(changed&&!confirm('Replace your edited reply and Internal note setting with the original unconfirmed reply? Your newer edits will be cleared. No message will be sent.'))return;
 if(pending!==operation||operation.sending||draft.conversation!==conversation)return;
 $('body').value=draft.body;$('internal').checked=draft.internal;updateReplyMode();$('body').focus();
 state('Original unconfirmed reply restored. Nothing was sent. Check its visibility, then use Send to retry.',true);
};
$('reply').onsubmit=async e=>{
 e.preventDefault();if(!conversation)return;
 // Keep operation identity across an ambiguous send. New input requires explicit retry/cancel.
 const draft={conversation,body:$('body').value,internal:$('internal').checked};
 if(!draft.body.trim()||new TextEncoder().encode(draft.body.trim()).length>12000){state('Enter a message of at most 12,000 UTF-8 bytes.',true);return}
 if(pending&&JSON.stringify(pending.draft)!==JSON.stringify(draft)){state('Retry the unchanged message first, or reload to abandon the uncertain send.',true);return}
 const retrying=pending!==null;
 pending??={draft,client_id:crypto.randomUUID()};
 const operation=pending;
 const button=e.submitter;operation.sending=true;button.disabled=true;updatePendingRestore();
 try{
  await api(draft.internal?'note':'send',{conversation:draft.conversation,body:draft.body,client_id:operation.client_id},false,operation);
  if(pending!==operation)return; // A cleared or replaced operation no longer owns this view.
  pending=null;if($('body').value===draft.body&&$('internal').checked===draft.internal)$('body').value='';syncDraftDepartureWarning();state('Reply saved.');await poll();
 }catch(error){if(pending!==operation)return;if(!retrying&&[400,422].includes(error.status))pending=null;state(error.message+' Your text is kept; Retry uses the same message ID.',true)}
 finally{if(!pending||pending===operation){operation.sending=false;button.disabled=false;updatePendingRestore()}}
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
function selfAssignmentControl(){
 $('assign-self').disabled=!conversation||version<1||![...$('assigned').options].some(row=>row.value===String(activeUser));
}
$('assign-self').onclick=()=>{
 const assigned=$('assigned');
 if(!conversation||version<1||![...assigned.options].some(row=>row.value===String(activeUser)))return;
 if(pending){state('Resolve the uncertain reply before changing assignment.',true);return}
 if(assigned.value===String(activeUser)){assigned.focus();state('You are already selected in this form. No assignment choice changed.');return}
 assigned.value=String(activeUser);assigned.dispatchEvent(new Event('change',{bubbles:true}));assigned.focus();
 state('Your assignment choice is not saved. Choose Update ticket to save it.');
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
function deviceControls(result){
 $('remember').disabled=result.remember_enabled!==true;
 $('remember').title=result.remember_enabled===true?'Use this only on a private device.':'Remembered support sessions are not available here.';
 $('enroll-device').disabled=result.remember_enabled!==true;
 $('manage-devices').disabled=result.persistent!==false;
 $('manage-devices').title=result.persistent===false?'Review your remembered support devices.':'Sign in to SiteCritter to manage remembered devices.';
 $('support-signin').hidden=result.persistent===false;
}
function clearPrivate(heading,forgetLink=true){
 stopNotifications();clearUnreadState();clearUnreadActivity();clearAssignmentActivity();clearSavedQueueFilterView();
 clearQuietHoursView();clearAlertAudience();
 batchTriage.clearPrivate();
 if(forgetLink)clearTicketLink();
 if($('support-configuration'))$('support-configuration').hidden=true;
 $('reply').querySelector('button').disabled=false;
 clearSearch();epoch++;conversation=0;cursor=0;pending=null;known.clear();rendered.clear();booted=false;activeUser=0;updatePendingRestore();inboxBefore=0;nextInboxBefore=0;inboxStatus='';inboxAssignment='';inboxReading='';inboxOrder='';$('ticket-order').value='';$('ticket-filter-status').value='';$('ticket-filter-assignment').value='';$('ticket-filter-reading').value='';$('inbox-empty').hidden=true;$('assign-self').disabled=true;
 ticketDirty=false;ticketConflict=false;notificationProblem=false;editVersion=0;$('refresh-ticket').hidden=true;
 $('inbox').replaceChildren();$('messages').replaceChildren();clearHistoryPage();$('body').value='';$('subject').textContent=heading;$('internal').checked=false;updateReplyMode();$('ticket-reference').textContent='';$('ticket-reference').hidden=true;resetTicketHandoff();
 $('workspace').replaceChildren(option('','Choose a support workspace'));$('assigned').replaceChildren(option('','Unassigned'));
 clearDeviceView();$('remember').disabled=true;$('manage-devices').disabled=true;$('support-signin').hidden=false;
}
function clearDeviceView(){
 deviceReadVersion++;
 $('device-password').value='';$('device-list').replaceChildren();$('devices').hidden=true;
 $('device-status').textContent='';$('device-expiry').value='all';deviceCursor='';$('more-devices').hidden=true;
}
// Keep exact device identity in memory only; never expose it as a DOM attribute.
const deviceButtonIds=new WeakMap();
async function loadDevices(before='',afterWrite=false){
 if(deviceBusy&&!afterWrite)return;
 const generation=epoch,read=++deviceReadVersion;
 let result;
 const expiry=$('device-expiry').value;
 try{result=await api('devices',{before,expiry},true)}
 catch(error){if(generation!==epoch||read!==deviceReadVersion)return;throw error}
 if(generation!==epoch||read!==deviceReadVersion)return;
 if(Number(result.user_id)!==activeUser){clearPrivate('Account changed. Reload support to continue.');state('Account changed. Reload support to continue.',true);return}
 const focusedDevice=deviceButtonIds.get(document.activeElement);let restoreFocus;
 $('device-list').replaceChildren();deviceCursor=result.cursor;$('more-devices').hidden=!result.has_more;
 for(const device of result.devices){
  const date=value=>new Date(Number(value)*1000).toLocaleString();
  const text=device.workspace+' · Device '+device.id.slice(-8)+(device.current?' · This browser':'')+
   ' · Created '+date(device.created_at)+' · Expires '+date(device.expires_at)+' · Idle access ends '+date(device.idle_until)+(device.expired?' · Expired':'');
  const row=node('li',text),button=node('button','Sign out device '+device.id.slice(-8));button.type='button';
  deviceButtonIds.set(button,device.id);if(device.id===focusedDevice)restoreFocus=button;
  button.onclick=()=>deviceChange('revoke-device',{device:device.id});row.append(button);$('device-list').append(row);
 }
 const description=expiry==='unexpired'?'not expired by date':(expiry==='expired'?'expired by date':'of any expiration');
 $('device-status').textContent=result.devices.length?'Showing your remembered support devices '+description+'.':
  (expiry==='all'?'No remembered support devices on this page.':'No remembered devices '+description+' on this page.');
 // Reconcile only a control removed by this result, never a newer focus choice.
 if(focusedDevice&&document.activeElement===document.body&&!$('devices').hidden)
  (restoreFocus||$('devices-title')).focus({preventScroll:Boolean(restoreFocus)});
}
async function showDevices(){
 $('devices').hidden=false;$('devices-title').focus();
 try{await loadDevices()}catch(error){$('device-status').textContent=error.message}
}
async function deviceChange(action,data={}){
 if(deviceBusy)return;
 if(!$('device-form').reportValidity())return;
 const password=$('device-password').value;$('device-password').value='';
 const generation=epoch,write=++deviceReadVersion;deviceBusy=true;$('device-expiry').disabled=true;
 $('device-status').textContent=action==='remember'?'Remembering this device…':
  action==='revoke-other-devices'?'Signing out other remembered devices…':'Signing out the selected device…';
 try{
  await api(action,{...data,password});
  if(generation!==epoch||write!==deviceReadVersion)return;
  await loadDevices('',true);
  if(generation!==epoch||$('devices').hidden)return;
  $('device-status').textContent=action==='remember'?'This private device is remembered.':
   action==='revoke-other-devices'?'Other remembered support devices are signed out. Your SiteCritter login continues.':'Remembered support device signed out. Your SiteCritter login continues.';
 }catch(error){if(generation===epoch&&!$('devices').hidden)$('device-status').textContent=error.status?error.message:'Device change could not be confirmed. Refresh your device list before trying again.'}
 finally{deviceBusy=false;$('device-expiry').disabled=false}
}
$('manage-devices').onclick=showDevices;
$('remember').onclick=async()=>{await showDevices();$('device-password').focus()};
$('device-form').onsubmit=e=>{e.preventDefault();deviceChange('remember')};
$('other-devices').onclick=()=>deviceChange('revoke-other-devices');
$('device-expiry').onchange=()=>{
 deviceCursor='';$('more-devices').hidden=true;$('device-list').replaceChildren();
 $('device-status').textContent='Loading matching remembered devices…';
 loadDevices().catch(error=>{$('device-status').textContent=error.message});
};
$('first-devices').onclick=()=>loadDevices().catch(error=>{$('device-status').textContent=error.message});
$('more-devices').onclick=()=>loadDevices(deviceCursor).catch(error=>{$('device-status').textContent=error.message});
$('close-devices').onclick=()=>{clearDeviceView();$('manage-devices').focus()};
$('forget').onclick=async()=>{
 try{await api('logout-device');stopNotifications();clearDeviceView();state('Persistent device revoked. Sign out of SiteCritter separately to end its platform session.')}
 catch(error){state(error.message,true)}
};
function clearSavedQueueFilterView(){
 filterScope=null;savedQueueFilters=null;
 $('saved-queue-filters').hidden=true;$('saved-queue-filter-status').textContent='';
}
function queueControls(values){
 [$('ticket-filter-status').value,$('ticket-filter-assignment').value,$('ticket-filter-reading').value]=values;
}
function renderSavedQueueFilters(message){
 $('apply-saved-queue-filters').hidden=!savedQueueFilters;
 $('forget-queue-filters').hidden=!savedQueueFilters;
 $('saved-queue-filter-status').textContent=message;
}
function loadSavedQueueFilters(){
 if(!Number.isSafeInteger(activeUser)||activeUser<1||!Number.isSafeInteger(workspace)||workspace<1){
  clearSavedQueueFilterView();return false;
 }
 const scope='sc-support:queue-filters:v1:'+activeUser+':'+workspace;
 if(scope===filterScope)return false;
 clearSavedQueueFilterView();filterScope=scope;
 try{
  const raw=sessionStorage.getItem(scope);
  if(typeof raw==='string'&&raw.length<=128)savedQueueFilters=queueFilterTuple(JSON.parse(raw));
 }catch{/* Storage is optional. Use the ordinary inbox defaults. */}
 $('saved-queue-filters').hidden=false;
 renderSavedQueueFilters(savedQueueFilters?'Saved filters are applied for this inbox.':'No default filters saved.');
 if(!savedQueueFilters||savedQueueFilters.every((value,index)=>value===[inboxStatus,inboxAssignment,inboxReading][index]))return false;
 [inboxStatus,inboxAssignment,inboxReading]=savedQueueFilters;
 inboxBefore=0;booted=false;
 queueControls(savedQueueFilters);
 return true;
}
$('save-queue-filters').onclick=()=>{
 if(!filterScope)return;
 if(busy){renderSavedQueueFilters('Wait for the inbox to finish loading before saving its filters.');return}
 const applied=queueFilterTuple([inboxStatus,inboxAssignment,inboxReading]);
 if(!applied)return;
 try{sessionStorage.setItem(filterScope,JSON.stringify(applied))}
 catch{renderSavedQueueFilters('This browser couldn’t save these filters for reopening. Your current view is unchanged.');return}
 savedQueueFilters=applied;
 renderSavedQueueFilters('Saved the applied filters for this inbox in this tab.');
};
$('apply-saved-queue-filters').onclick=async()=>{
 if(!filterScope||!savedQueueFilters)return;
 if(busy){renderSavedQueueFilters('Wait for the inbox to finish loading before applying saved filters.');return}
 const scope=filterScope;
 queueControls(savedQueueFilters);
 if(await ticketPage(0,...savedQueueFilters)&&scope===filterScope)
  renderSavedQueueFilters('Saved filters are applied for this inbox.');
};
$('forget-queue-filters').onclick=()=>{
 if(!filterScope)return;
 try{sessionStorage.removeItem(filterScope)}
 catch{renderSavedQueueFilters('This browser couldn’t remove the saved filters.');return}
 savedQueueFilters=null;
 renderSavedQueueFilters('Forgot the default filters. Your current view is unchanged.');
};
function scheduledQuiet(){
 const local=new Date();
 return inQuietHours(scheduledHours,local.getHours()*60+local.getMinutes());
}
function temporarilyPaused(){return notificationPauseUntil>Date.now()}
function notificationsQuiet(){return quiet||temporarilyPaused()||scheduledQuiet()}
function renderNotificationPause(){
 const paused=temporarilyPaused();
 if(!paused)notificationPauseUntil=0;
 const container=$('temporary-alert-pause'),button=$('pause-browser-alerts'),status=$('pause-browser-alerts-status');
 if(!container||!button||!status)return;
 container.hidden=!hoursScope;
 const label=paused?'End 30-minute pause':'Pause alerts for 30 minutes';
 const message=paused?'Browser alerts are paused. Inbox updates and unread counts still arrive.':'No temporary pause. Quiet mode and scheduled quiet hours still apply.';
 if(button.textContent!==label)button.textContent=label;
 if(status.textContent!==message)status.textContent=message;
}
const alertPauseButton=$('pause-browser-alerts');
if(alertPauseButton)alertPauseButton.onclick=()=>{
 if(!hoursScope)return;
 if(temporarilyPaused()){notificationPauseUntil=0}
 else{notificationPauseUntil=Date.now()+notificationPauseMilliseconds;closeNotification();closeTestNotification()}
 renderNotificationPause();
};
function refreshQuietHours(){
 if(!hoursScope)return;
 renderNotificationPause();
 const muted=scheduledQuiet();
 if(muted){closeNotification();closeTestNotification()}
 const text=!scheduledHours?'No quiet hours set.':muted
  ?'Quiet hours are on now. The inbox and unread counts still update.'
  :'Quiet hours are set for '+scheduledHours.start+' to '+scheduledHours.end+' in your device’s local time.';
 const status=$('quiet-hours-status');
 if(status.textContent!==text)status.textContent=text;
}
function clearQuietHoursView(){
 hoursScope=null;scheduledHours=null;notificationPauseUntil=0;
 renderNotificationPause();
 $('quiet-hours').hidden=true;$('quiet-hours-start').value='';$('quiet-hours-end').value='';
 $('quiet-hours-status').textContent='';$('quiet-hours-error').textContent='';
}
function loadQuietHours(){
 if(!Number.isSafeInteger(workspace)||workspace<1||!Number.isSafeInteger(activeUser)||activeUser<1){
  clearQuietHoursView();return;
 }
 const scope='sc-support:quiet-hours:v1:'+activeUser+':'+workspace;
 if(hoursScope!==scope){
  clearQuietHoursView();hoursScope=scope;
  try{
   const saved=JSON.parse(sessionStorage.getItem(scope));
   if(saved&&Array.isArray(saved)&&saved.length===2)scheduledHours=quietHours(saved[0],saved[1]);
  }catch{/* This window can still keep an unsaved session preference. */}
  $('quiet-hours-start').value=scheduledHours?.start||'';
  $('quiet-hours-end').value=scheduledHours?.end||'';
  $('quiet-hours').hidden=false;
 }
 refreshQuietHours();
}
$('quiet-hours-form').onsubmit=event=>{
 event.preventDefault();
 if(!hoursScope)return;
 const schedule=quietHours($('quiet-hours-start').value,$('quiet-hours-end').value);
 if(!schedule){$('quiet-hours-error').textContent='Choose different start and end times.';return}
 scheduledHours=schedule;
 try{sessionStorage.setItem(hoursScope,JSON.stringify([schedule.start,schedule.end]))}catch{/* In-memory preference still applies. */}
 $('quiet-hours-error').textContent='';
 refreshQuietHours();
};
$('clear-quiet-hours').onclick=()=>{
 if(!hoursScope)return;
 try{sessionStorage.removeItem(hoursScope)}catch{/* In-memory preference is cleared regardless. */}
 scheduledHours=null;$('quiet-hours-start').value='';$('quiet-hours-end').value='';
 $('quiet-hours-error').textContent='';
 refreshQuietHours();
};
function mayAlertFor(ticket){
 if(alertAudience==='unassigned')return ticket.assigned_user_id===null;
 return alertAudience==='all'||(activeUser>0&&Number(ticket.assigned_user_id)===activeUser);
}
function normalizeAlertAudience(value){
 return value==='mine'||value==='unassigned'?value:'all';
}
function clearAlertAudience(){
 alertAudienceScope=null;alertAudience='all';
 $('alert-audience').hidden=true;$('alert-audience-choice').value='all';
}
function loadAlertAudience(){
 if(!Number.isSafeInteger(workspace)||workspace<1||!Number.isSafeInteger(activeUser)||activeUser<1){
  clearAlertAudience();return;
 }
 const scope='sc-support:alert-audience:v1:'+activeUser+':'+workspace;
 if(alertAudienceScope===scope)return;
 clearAlertAudience();alertAudienceScope=scope;
 try{alertAudience=normalizeAlertAudience(sessionStorage.getItem(scope))}catch{/* The in-memory default remains available. */}
 $('alert-audience-choice').value=alertAudience;$('alert-audience').hidden=false;
}
$('alert-audience-choice').onchange=()=>{
 if(!alertAudienceScope)return;
 alertAudience=normalizeAlertAudience($('alert-audience-choice').value);
 closeNotification();
 try{sessionStorage.setItem(alertAudienceScope,alertAudience)}catch{/* The current window still uses the choice. */}
};
function closeNotification(){
 const previous=visibleNotification;visibleNotification=null;visibleNotificationTicket=null;
 if(previous){try{previous.close()}catch{/* The inbox remains the fallback. */}}
}
function closeTestNotification(){
 window.clearTimeout(testNotificationTimer);
 const previous=visibleTestNotification;visibleTestNotification=null;
 if(previous){try{previous.close()}catch{/* Dismissing the sample is best effort. */}}
}
function stopNotifications(message='Notifications are off for this window.'){
 notificationGeneration++;notify=false;notificationProblem=false;closeNotification();closeTestNotification();
 $('test-notification-status').textContent='';
 $('notify').textContent='Enable notifications';$('notify').disabled=false;
 $('notification-status').textContent=message;
}
$('notify').onclick=async()=>{
 if(notify){stopNotifications();return}
 if(!workspace||!activeUser||!booted){
  stopNotifications('Open a support inbox before enabling notifications.');return;
 }
 if(!('Notification'in window)){stopNotifications('This browser does not support notifications. Use the inbox.');return}
 const attempt=++notificationGeneration,boundWorkspace=workspace,boundUser=activeUser;
 $('notify').disabled=true;
 let permission;
 try{permission=Notification.permission==='default'?await Notification.requestPermission():Notification.permission}
 catch{if(attempt===notificationGeneration)stopNotifications('Browser notifications are unavailable. Use the inbox.');return}
 if(attempt!==notificationGeneration||boundWorkspace!==workspace||boundUser!==activeUser)return;
 if(permission!=='granted'){
  stopNotifications(permission==='denied'?'Browser permission is blocked. You can change it in your browser settings.':'Notifications are off. The inbox remains available.');
  return;
 }
 notify=true;notificationProblem=false;
 $('notify').textContent='Disable notifications';$('notify').disabled=false;
 $('notification-status').textContent='Foreground notifications are on for this window.';
};
$('test-notification').onclick=()=>{
 const status=$('test-notification-status');
 if(!workspace||!activeUser||!booted){
  status.textContent='Open a support inbox before trying a test alert.';return;
 }
 if(!('Notification'in window)){
  status.textContent='This browser does not support notifications. Use the inbox for updates.';return;
 }
 if(!notify||Notification.permission!=='granted'){
  status.textContent='Enable notifications in this window before trying a test alert.';return;
 }
 if(notificationsQuiet()){
  status.textContent='Alerts are paused in this window. Your inbox still receives updates.';return;
 }
 try{
  closeTestNotification();
  // A sample never reads ticket data and cannot open a conversation.
  visibleTestNotification=new Notification('SiteCritter support test',{body:'This is a sample alert. No ticket has changed.',tag:'sc-support-test'});
  testNotificationTimer=window.setTimeout(closeTestNotification,6000);
  status.textContent='Test requested. If no alert appears, check your device notification settings. Your inbox still receives updates.';
 }catch{
  stopNotifications('Browser notifications are unavailable. Use the inbox.');
  status.textContent='This browser could not show a test alert. Your inbox still receives updates.';
 }
};
$('quiet').onclick=()=>{
 quiet=!quiet;
 if(quiet){closeNotification();closeTestNotification()}
 $('quiet').setAttribute('aria-pressed',String(quiet));
};
document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible')poll()});
const initial=new URL(location.href).searchParams.get('workspace');
const requestedWorkspace=initial&&/^[0-9]+$/.test(initial)?Number(initial):0;
const ticketParameter=new URL(location.href).searchParams.get('ticket');
let initialTicket=ticketParameter&&/^[1-9][0-9]*$/.test(ticketParameter)&&Number.isSafeInteger(Number(ticketParameter))?Number(ticketParameter):0;
(async()=>{
 try{
  const result=await api('workspaces',{workspace:requestedWorkspace},true);choices('workspace',result.workspaces,'Choose a support workspace');
  activeUser=Number(result.user_id);csrf=result.csrf;deviceControls(result);
  const legacy=result.legacy_workspace_setup===true;
  if($('support-configuration'))$('support-configuration').hidden=legacy||result.assigned_configuration!==true;
  $('workspace-form').hidden=!legacy;
  const sole=result.workspaces.length===1?String(result.workspaces[0].id):'';
  const requested=initial||(result.persistent===true?sole:'');
  const selected=legacy
   ?(requested&&result.workspaces.some(row=>String(row.id)===requested)?requested:'')
   :sole;
  if(selected){
   $('workspace').value=selected;$('workspace-form').requestSubmit();
  }else if(legacy&&result.workspaces.length){
   state('Choose a support workspace.');
  }else{
   $('subject').textContent='Support access unavailable';
   state(result.workspaces.length?'The right inbox could not be identified. Contact SiteCritter for help.':'No support inbox is available for this account.');
  }
 }catch(error){state(error.message,true)}
})();
if(!panelSurface&&'serviceWorker'in navigator)navigator.serviceWorker.register('/support/sw.js',{scope:'/support/'}).catch(()=>{});

// Remove private DOM/password/draft snapshots before history navigation. Network-only SW caches are separate from browser back/forward snapshots.
window.addEventListener('pagehide',()=>clearPrivate('Sign in to continue',false));
window.addEventListener('pageshow',event=>{if(event.persisted)location.reload()});
