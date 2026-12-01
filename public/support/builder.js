const root=document.getElementById('builder-support-widget');
if(root){
 const $=name=>document.getElementById('builder-support-'+name),key='sc-builder-support-retry:'+root.dataset.endpoint;
 let state=null,busy=false,dirty=false,needsReload=false,generation=0;
 const say=(text,error=false)=>{$('status').textContent=text;$('status').setAttribute('role',error?'alert':'status')};
 function option(value,text){const o=document.createElement('option');o.value=String(value);o.textContent=text;return o}
 function controls(){for(const name of ['site','password','save'])$(name).disabled=busy||!state||(name==='save'&&$('site').value==='-1');for(const name of ['reload','clear'])$(name).disabled=busy}
 function clear(){generation++;state=null;dirty=false;$('password').value='';$('password').disabled=true;$('site').replaceChildren(option(0,'Off'));$('site').disabled=true;$('save').disabled=true;$('origin').textContent=''}
 function pending(){try{return JSON.parse(sessionStorage.getItem(key)||'null')}catch{throw Error('Temporary retry storage is unavailable. No change was sent.')}}
 async function api(data){
  if(!navigator.onLine)throw Error('You are offline. Reconnect before saving widget settings.');
  const r=await fetch(root.dataset.endpoint,{credentials:'same-origin',cache:'no-store',...(data?{method:'POST',headers:{'Content-Type':'application/json','X-Support-User':String(state.user_id)},body:JSON.stringify({...data,_csrf:state.csrf})}:{})});
  const v=await r.json();if(!r.ok){if([401,403].includes(r.status)){clear();say(v.error||'Sign in again before configuring support.',true);try{sessionStorage.removeItem(key)}catch{}}const e=Error(v.error||'Widget settings unavailable.');e.status=r.status;throw e}
  if(state&&v.user_id!==state.user_id){clear();try{sessionStorage.removeItem(key)}catch{}throw Error('Account changed. Reload Builder before continuing.')}return v;
 }
 function display(value,keep=false){
  const choice=keep?$('site').value:null;state=value;
  $('site').replaceChildren(option(0,'Off'),...value.choices.map(s=>option(s.id,s.workspace+' · '+s.name+(s.enabled?'':' · Support site disabled'))));
  if(value.selected===-1){$('site').append(option(-1,'Configured widget — manager access required'))}
  const selected=choice!==null?choice:String(value.selected);
  if([...$('site').options].some(o=>o.value===selected))$('site').value=selected;
  else{$('site').append(option(-1,'Your unsaved choice is no longer available'));$('site').value='-1'}
  $('origin').textContent=value.origin?'Website origin: '+value.origin:'Connect a primary HTTPS domain before choosing a widget.';
  if(value.has_more)$('origin').textContent+=' More matching sites require assistance from your administrator.';
  $('site').disabled=false;$('password').disabled=false;$('save').disabled=$('site').value==='-1';
 }
 async function load(keep=false){if(busy)return;busy=true;controls();try{const g=generation,v=await api();if(g!==generation)return;
  let record=pending();if(record&&record.user!==v.user_id){sessionStorage.removeItem(key);record=null}
  display(v,keep);needsReload=false;
  if(record){if([...$('site').options].some(o=>o.value===String(record.site)))$('site').value=String(record.site);say('A previous change was not confirmed. Re-enter your password to retry the same choice, or review its saved state in another tab.',true)}
  else say(keep?'Current widget settings loaded. Your unsaved choice is kept.':'Current widget setting loaded. Save a choice, then publish your website to apply it.');
  }finally{busy=false;controls()}
 }
 $('site').onchange=()=>{dirty=true;$('save').disabled=$('site').value==='-1';say('Unsaved widget choice. Save it before publishing.')};
 $('form').onsubmit=async event=>{
  event.preventDefault();if(busy||!state)return;if(needsReload){say('Reload current widget settings before saving. Your choice is kept.',true);return}
  if(!$('password').reportValidity())return;
  const password=$('password').value;$('password').value='';const g=generation;busy=true;controls();let sent=false;
  try{
   let record=pending();const site=Number($('site').value);
   if(record&&(record.user!==state.user_id||record.site!==site)){throw Error('An uncertain request has a different choice. Retry it unchanged, or review the saved setting before clearing its retry record.')}
   record??={user:state.user_id,site,version:state.version,operation:crypto.randomUUID()};sessionStorage.setItem(key,JSON.stringify(record));
   sent=true;const result=await api({site,version:record.version,operation:record.operation,password});if(g!==generation)return;
   sessionStorage.removeItem(key);dirty=false;display(result);say('Widget setting saved. Publish your website to apply it.');
  }catch(error){
   if(error.status>=400&&error.status<500){try{sessionStorage.removeItem(key)}catch{}if(error.status===409&&error.message.startsWith('Widget settings changed.'))needsReload=true}
   if(g===generation)say(sent&&!error.status?'The save could not be confirmed. Your choice and retry identity are kept. Re-enter your password to retry unchanged.':error.message,true);
  }finally{busy=false;controls()}
 };
 $('reload').onclick=()=>load(dirty).catch(e=>say(e.message,true));
 $('clear').onclick=()=>{if(confirm('The uncertain change may already be saved. Clear its retry record, then reload and review current settings before another change?')){try{sessionStorage.removeItem(key);needsReload=true;say('Retry record cleared. Reload and review current widget settings before saving.')}catch{say('Temporary retry storage is unavailable.',true)}}};
 window.addEventListener('pagehide',clear);window.addEventListener('pageshow',e=>{if(e.persisted)location.reload()});
 window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue=''}});
 load().catch(e=>say(e.message,true));
}
